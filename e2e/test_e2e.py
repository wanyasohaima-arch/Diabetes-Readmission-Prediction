"""End-to-end tests for the running stack (frontend + PHP API + ML service).

Start the stack first (docker compose up -d --build), then run:
    python -m unittest e2e/test_e2e.py -v

Uses only the Python standard library. Settings:
    API_URL       default http://localhost:8080
    FRONTEND_URL  default http://localhost:4200
    ORIGIN        default http://localhost:4200 (must be in CORS_ALLOWED_ORIGINS)
"""

import json
import os
import time
import unittest
import urllib.error
import urllib.request
import uuid

API = os.environ.get("API_URL", "http://localhost:8080").rstrip("/")
FRONTEND = os.environ.get("FRONTEND_URL", "http://localhost:4200").rstrip("/")
ORIGIN = os.environ.get("ORIGIN", "http://localhost:4200")


def call(method, url, body=None, token=None, headers=None):
    """Return (status, headers, decoded JSON or text)."""
    data = None if body is None else json.dumps(body).encode()
    req = urllib.request.Request(url, data=data, method=method)
    req.add_header("Accept", "application/json")
    if body is not None:
        req.add_header("Content-Type", "application/json")
    if token:
        req.add_header("Authorization", f"Bearer {token}")
    for name, value in (headers or {}).items():
        req.add_header(name, value)
    try:
        with urllib.request.urlopen(req, timeout=30) as res:
            status, res_headers, raw = res.status, dict(res.headers), res.read()
    except urllib.error.HTTPError as err:
        with err:
            status, res_headers, raw = err.code, dict(err.headers), err.read()
    text = raw.decode("utf-8", errors="replace")
    try:
        return status, res_headers, json.loads(text) if text else None
    except json.JSONDecodeError:
        return status, res_headers, text


def wait_until_ready(seconds=120):
    deadline = time.time() + seconds
    while time.time() < deadline:
        try:
            status, _, body = call("GET", f"{API}/api/health")
            if status == 200 and body.get("ml_service") == "ok":
                return
        except (urllib.error.URLError, ConnectionError, OSError):
            pass
        time.sleep(3)
    raise RuntimeError("The stack did not become healthy in time.")


class EndToEndTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        wait_until_ready()
        cls.email = f"e2e-{uuid.uuid4().hex[:10]}@example.com"
        cls.password = "e2e-password-123"

    def register_and_login(self):
        status, _, body = call("POST", f"{API}/api/auth/register",
                               {"name": "E2E User", "email": self.email, "password": self.password})
        self.assertIn(status, (201, 409), body)
        status, _, body = call("POST", f"{API}/api/auth/login", {"email": self.email, "password": self.password})
        self.assertEqual(status, 200, body)
        return body["token"]

    def test_01_health_reports_all_services(self):
        status, _, body = call("GET", f"{API}/api/health")
        self.assertEqual(status, 200, body)
        self.assertEqual(body["database"], "ok")
        self.assertEqual(body["ml_service"], "ok")

    def test_02_cors_allows_the_frontend_origin(self):
        status, headers, _ = call("OPTIONS", f"{API}/api/records", headers={
            "Origin": ORIGIN, "Access-Control-Request-Method": "GET",
            "Access-Control-Request-Headers": "authorization"})
        self.assertEqual(status, 204)
        self.assertEqual(headers.get("Access-Control-Allow-Origin"), ORIGIN)
        _, headers, _ = call("GET", f"{API}/api/health", headers={"Origin": "http://not-allowed.example"})
        self.assertNotIn("Access-Control-Allow-Origin", headers)

    def test_03_protected_routes_need_login(self):
        self.assertEqual(call("GET", f"{API}/api/records")[0], 401)
        self.assertEqual(call("POST", f"{API}/api/predictions", {"record_id": 1})[0], 401)

    def test_04_register_login_and_profile(self):
        token = self.register_and_login()
        status, _, body = call("GET", f"{API}/api/auth/me", token=token)
        self.assertEqual(status, 200, body)
        self.assertEqual(body["user"]["email"], self.email)
        status, _, _ = call("POST", f"{API}/api/auth/login", {"email": self.email, "password": "wrong-password"})
        self.assertEqual(status, 401)

    def test_05_record_catalog_and_details(self):
        token = self.register_and_login()
        status, _, body = call("GET", f"{API}/api/records", token=token)
        self.assertEqual(status, 200, body)
        self.assertGreaterEqual(len(body["records"]), 10)
        first = body["records"][0]["id"]
        status, _, body = call("GET", f"{API}/api/records/{first}", token=token)
        self.assertEqual(status, 200, body)
        self.assertEqual(len(body["record"]["features"]), 41)

    def test_06_research_prediction_is_saved(self):
        token = self.register_and_login()
        status, _, body = call("POST", f"{API}/api/predictions", {"record_id": 1}, token=token)
        self.assertEqual(status, 201, body)
        prediction = body["prediction"]
        self.assertTrue(0 <= prediction["probability"] <= 1)
        self.assertEqual(prediction["model"], "Hist Gradient Boosting")

        status, _, body = call("GET", f"{API}/api/predictions", token=token)
        self.assertEqual(status, 200, body)
        self.assertIn(prediction["id"], [p["id"] for p in body["predictions"]])
        status, _, body = call("GET", f"{API}/api/predictions/{prediction['id']}", token=token)
        self.assertEqual(status, 200, body)

    def test_07_more_inpatient_visits_raise_the_risk(self):
        token = self.register_and_login()
        _, _, record = call("GET", f"{API}/api/records/1", token=token)
        features = dict(record["record"]["features"], number_inpatient=0)
        _, _, low = call("POST", f"{API}/api/predictions", {"record_id": 1, "features": features}, token=token)
        features["number_inpatient"] = 8
        _, _, high = call("POST", f"{API}/api/predictions", {"record_id": 1, "features": features}, token=token)
        self.assertGreater(high["prediction"]["probability"], low["prediction"]["probability"])

    def test_08_invalid_values_are_rejected(self):
        token = self.register_and_login()
        _, _, record = call("GET", f"{API}/api/records/1", token=token)
        features = dict(record["record"]["features"], number_inpatient=99)
        status, _, body = call("POST", f"{API}/api/predictions", {"record_id": 1, "features": features}, token=token)
        self.assertEqual(status, 422, body)
        self.assertIn("number_inpatient", body["errors"])

    def test_09_frontend_is_served_with_its_settings(self):
        status, _, html = call("GET", f"{FRONTEND}/")
        self.assertEqual(status, 200)
        self.assertIn("<app-root", html)
        status, _, config = call("GET", f"{FRONTEND}/config.json")
        self.assertEqual(status, 200)
        self.assertIn("apiBaseUrl", config)


if __name__ == "__main__":
    unittest.main()
