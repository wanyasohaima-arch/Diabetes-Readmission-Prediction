# Diabetes 30-Day Readmission: Research to Production DevOps Pipeline

End-to-end, multi-technology research platform for the BSSE Semester VII DevOps capstone.
An **Angular** UI talks to a **PHP** REST API, which calls a **Python** machine-learning
service. Everything runs in **Docker Compose**, is checked by **three GitHub Actions
pipelines**, is configured with **Ansible**, and is described in an **IEEE LaTeX paper**.
Deployment to **AWS EC2** is scripted but has not been run yet ([section 5](#5-aws-ec2-and-ansible)).

> Research and teaching prototype. Not for clinical use. Do not enter real patient data.

| | |
|---|---|
| **Author** | Sohaima Wanya (232054, BSSE-7B), Department of Creative Technologies, Air University |
| **Live demo** | _added after AWS deployment_ |
| **Paper** | [paper/Journal_Manuscript.pdf](paper/Journal_Manuscript.pdf) |

---

## 1. Research contribution and dataset

**Title:** *Associated but Not Predictive: The Diagnosis-Specific Value of HbA1c Information
for 30-Day Readmission Prediction in Hospitalized Patients with Diabetes*

- **Problem:** about 11% of hospital stays of patients with diabetes are followed by
  readmission within 30 days. Predicting which patients are at risk helps target follow-up care.
- **Baseline paper:** B. Strack et al., "Impact of HbA1c measurement on hospital readmission
  rates: analysis of 70,000 clinical database patient records," *BioMed Research
  International*, 2014, doi: [10.1155/2014/781670](https://doi.org/10.1155/2014/781670).
  It showed that the *association* between HbA1c testing and readmission depends on the
  primary diagnosis.
- **Novel contribution:** we test whether HbA1c information improves the *prediction* of
  readmission, overall and in 9 primary-diagnosis groups, with two model families, repeated
  cross-validation, paired bootstrap confidence intervals and a heterogeneity test
  ([research/hba1c_by_diagnosis.py](research/hba1c_by_diagnosis.py)).
- **Dataset:** Diabetes 130-US Hospitals (UCI, CC BY 4.0), 101,766 encounters, in
  [dataset/](dataset/) with a [data dictionary](dataset/README.md).

**Results** (69,970 patients, 5-fold cross-validation)

| Model | AUC without HbA1c | Change when HbA1c is added (95% CI) |
|---|---|---|
| Logistic regression | 0.646 | -0.0000 (-0.0007 to +0.0006) |
| Gradient boosting | 0.652 | -0.0010 (-0.0033 to +0.0015) |

HbA1c testing is associated with readmission, but adding it does not improve prediction,
overall or in any diagnosis group (heterogeneity p = 0.14 and 0.13).

The deployed application serves the best model from the 12-model comparison
([research/train_all_models.py](research/train_all_models.py)): Hist Gradient Boosting,
41 inputs, test ROC-AUC 0.68, accuracy 0.889, recall 0.009 at the 0.5 cut-off. Its low
recall is shown to users next to every result.

## 2. Multi-technology architecture

```mermaid
flowchart LR
    B[Browser] -->|HTTP :4200 / :80| F["frontend<br/>Angular 22 on nginx"]
    B -->|REST + JSON, CORS :8080| P["backend-php<br/>PHP 8.4-FPM + nginx<br/>SQLite"]
    P -->|HTTP on drp-network| M["ml-service<br/>Flask + gunicorn<br/>scikit-learn model"]
    subgraph Docker Compose: drp-network bridge
      F
      P
      M
    end
```

| Service | Folder | Technology | Role |
|---|---|---|---|
| `frontend` | [frontend/](frontend/) | Angular 22, served by nginx | Login and registration, patient record catalog, prediction form, prediction history |
| `backend-php` | [backend-php/](backend-php/) | PHP 8.4, Composer, PHP-FPM + nginx, SQLite | REST API: accounts and sessions, record catalog, calls the ML service, stores results; CORS |
| `ml-service` | [ml-service/](ml-service/) | Python 3.11, Flask, gunicorn, scikit-learn | Internal inference API, reachable only from `backend-php` |

**Request flow:** the browser loads Angular from `frontend` and calls the PHP API directly
(cross-origin, allowed by `CORS_ALLOWED_ORIGINS`). For a prediction, `backend-php` checks the
login token, sends the 41 patient values to `ml-service` over the private Docker network,
saves the result for the user and returns it.

### PHP REST API

| Method | Path | Login | Purpose |
|---|---|---|---|
| GET | `/api/health` | no | Status of the database and ML service |
| POST | `/api/auth/register` | no | Create an account (returns a session token) |
| POST | `/api/auth/login` | no | Log in (returns a session token) |
| POST | `/api/auth/logout` | yes | End the session |
| GET | `/api/auth/me` | yes | Current user |
| GET | `/api/model-info` | no | Model inputs and test metrics (from the ML service) |
| GET | `/api/records`, `/api/records/{id}` | yes | Patient record catalog and details |
| POST | `/api/predictions` | yes | Predict for a record (optionally with edited values) and save it |
| GET | `/api/predictions`, `/api/predictions/{id}` | yes | The user's prediction history |

## 3. Running the platform

### With Docker Compose (one command)

```bash
cp .env.example .env          # Windows PowerShell: Copy-Item .env.example .env
docker compose up -d --build
docker compose ps
```

Open <http://localhost:4200>, create an account, open a patient record and click
**Estimate readmission risk**. Stop everything with `docker compose down`.

All runtime settings are in [.env.example](.env.example): image prefix and version tag,
ports, `API_BASE_URL` (where the browser reaches the API), `CORS_ALLOWED_ORIGINS`,
`DB_PATH`, `ML_SERVICE_URL` and `TOKEN_TTL_HOURS`. Images are tagged
`diabetes-readmission/<service>:v1.0.0`; after the E2E gate passes, the integration pipeline
also tags them `:latest` and stores them as a build artifact, which the deploy job loads on EC2.

### Without Docker (development)

```bash
# ML service (Python 3.11+)
cd ml-service && python -m venv venv && venv/bin/pip install -r requirements.txt
venv/bin/python app.py                        # http://127.0.0.1:5000

# PHP backend (PHP 8.4 + Composer)
cd backend-php && composer install
ML_SERVICE_URL=http://127.0.0.1:5000 DB_PATH=./app.sqlite php -S localhost:8080 -t public

# Angular frontend (Node 26)
cd frontend && npm ci && npm start             # http://localhost:4200
```

### Tests

```bash
cd backend-php && composer lint && composer analyse && composer test   # php -l, PHPStan, PHPUnit
cd frontend && npx ng lint && npm test -- --watch=false               # ESLint, Vitest
cd ml-service && python -m unittest discover -s tests                 # ML service
python -m unittest e2e/test_e2e.py -v                                 # E2E, with the stack running
```

## 4. CI/CD pipelines

| Workflow | Runs when | Steps |
|---|---|---|
| [backend-ci.yml](.github/workflows/backend-ci.yml) | `backend-php/**` changes | PHP 8.4, `composer install`, `php -l`, PHPStan level 6, PHPUnit, packaged build artifact |
| [frontend-ci.yml](.github/workflows/frontend-ci.yml) | `frontend/**` changes | Node 26, `npm ci`, ESLint, TypeScript check, Vitest, production build artifact |
| [integration-e2e.yml](.github/workflows/integration-e2e.yml) | every push / PR to `main` and `develop` | ML tests, `docker compose up --build --wait`, E2E tests, then (on `main`) package the `v1.0.0`/`latest` images and deploy them to EC2 |

The two component pipelines use path filters, so a backend failure never runs, passes or
fails the frontend pipeline, and the reverse. In the integration pipeline, `package` and
`deploy` depend on `e2e` (`needs:`), so a failing E2E test blocks deployment.

**Branches:** `main` (released), `develop` (integration), `feature/*` (work in progress).

### Evidence

| Backend CI (PHP) | Frontend CI (Angular) |
|---|---|
| ![Backend CI passed](docs/evidence/07-ci-backend.jpg) | ![Frontend CI passed](docs/evidence/08-ci-frontend.jpg) |

**Integration & E2E quality gate:** E2E tests, then packaging, then deployment.

![Integration and E2E pipeline passed](docs/evidence/09-ci-integration-e2e.jpg)

**Local run:** [docker compose ps](docs/evidence/04-compose-ps.txt) (three healthy containers) and
[E2E results](docs/evidence/05-local-e2e.txt) (9/9 passed).

| Patient records | Prediction from the research model | Prediction history |
|---|---|---|
| ![Records](docs/evidence/01-local-records.jpg) | ![Prediction](docs/evidence/02-local-prediction.jpg) | ![History](docs/evidence/03-local-history.jpg) |

## 5. AWS EC2 and Ansible

### EC2: prepared, not deployed yet

**The application is not running on EC2, so there is no live URL.** AWS account verification
requires a payment card, which was not available. What is ready:

- [deploy/ec2-setup.sh](deploy/ec2-setup.sh) sets up an Ubuntu 24.04 server (Docker, Compose, Ansible,
  swap, `.env`) and starts the stack. Only its syntax has been checked, not a run on EC2.
- The `deploy` job in [integration-e2e.yml](.github/workflows/integration-e2e.yml) copies the tested images to
  the server over SSH. **It shows green in the screenshot above because it skips itself** while the
  `EC2_HOST` secret is not set.

Planned Security Group (inbound):

| Port | Purpose | Source |
|---|---|---|
| 22 | SSH | administrator's IP only |
| 80, 443 | Web UI | anywhere |
| 8080 | PHP REST API | anywhere |

The ML service (5000) is internal to the Docker network and is not opened.

### Ansible: run locally

[ansible/install_monitoring.yml](ansible/install_monitoring.yml) installs and verifies `net-tools` in all
containers listed in [ansible/inventory.ini](ansible/inventory.ini). With the stack running:

```bash
cd ansible
ansible-galaxy collection install -r requirements.yml
ansible-playbook install_monitoring.yml
```

The first run changed each container once and the second changed none, so the playbook is
idempotent: [Ansible output](docs/evidence/06-ansible-local.txt).

## 6. Research manuscript

The IEEE-format manuscript is written in Overleaf. The LaTeX source and the compiled PDF are
in [paper/](paper/).

## Repository layout

```
backend-php/     PHP REST API (Composer, PHPUnit, PHPStan, Dockerfile)
ml-service/      Python/Flask inference service with the trained model
frontend/        Angular UI (ESLint, Vitest, Dockerfile)
dataset/         diabetic_data.csv, data dictionary, catalog builder
research/        model training, results and the HbA1c-by-diagnosis analysis
e2e/             end-to-end tests for the running stack
ansible/         inventory.ini and install_monitoring.yml
deploy/          EC2 setup script (not yet run on EC2)
paper/           LaTeX source and compiled PDF (Journal_Manuscript.pdf)
.github/workflows/  backend-ci.yml, frontend-ci.yml, integration-e2e.yml
compose.yaml     three services on the drp-network bridge
.env.example     runtime settings template
```

## AI use

Claude (Anthropic) was used to help write code, configuration and documentation. The author
reviewed the work and is responsible for it.
