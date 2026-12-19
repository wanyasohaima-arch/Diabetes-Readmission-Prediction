#!/bin/bash
# First-time setup of an Ubuntu 24.04 EC2 server. Run as root, or paste as EC2 "User data".
# Installs Docker, Compose and Ansible, adds swap, clones the repository, and starts the stack.
set -euo pipefail

REPO=https://github.com/wanyasohaima-arch/Diabetes-Readmission-Prediction.git
APP=/home/ubuntu/app

# Small instances have about 1 GB of RAM, which is not enough for the Angular build.
if [ ! -f /swapfile ]; then
  fallocate -l 3G /swapfile
  chmod 600 /swapfile
  mkswap /swapfile
  swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y docker.io docker-buildx docker-compose-v2 git ansible
systemctl enable --now docker
usermod -aG docker ubuntu

[ -d "$APP/.git" ] || sudo -u ubuntu git clone "$REPO" "$APP"

# The public address comes from the EC2 instance metadata service (IMDSv2).
TOKEN=$(curl -sf -X PUT http://169.254.169.254/latest/api/token -H 'X-aws-ec2-metadata-token-ttl-seconds: 300')
IP=$(curl -sf -H "X-aws-ec2-metadata-token: $TOKEN" http://169.254.169.254/latest/meta-data/public-ipv4)

cd "$APP"
sudo -u ubuntu cp .env.example .env
sed -i \
  -e "s#^FRONTEND_PORT=.*#FRONTEND_PORT=80#" \
  -e "s#^API_PORT=.*#API_PORT=8080#" \
  -e "s#^API_BASE_URL=.*#API_BASE_URL=http://$IP:8080#" \
  -e "s#^CORS_ALLOWED_ORIGINS=.*#CORS_ALLOWED_ORIGINS=http://$IP#" .env

# One image at a time keeps memory use low.
for svc in ml-service backend-php frontend; do docker compose build "$svc"; done
docker compose up -d --wait --wait-timeout 300
docker compose ps
echo "Live at http://$IP"
