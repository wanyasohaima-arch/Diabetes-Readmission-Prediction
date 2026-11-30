import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from app import FIELDS, app  # noqa: E402


def sample():
    return {f["name"]: f["default"] for f in FIELDS}


class TestApi(unittest.TestCase):
    def setUp(self):
        self.client = app.test_client()

    def test_health(self):
        r = self.client.get("/api/health")
        self.assertEqual(r.status_code, 200)
        self.assertEqual(r.json["status"], "ok")

    def test_model_info_lists_every_model_input(self):
        r = self.client.get("/api/model-info")
        self.assertEqual(len(r.json["fields"]), 41)
        self.assertIn("recall", r.json["test_metrics"])

    def test_valid_prediction(self):
        r = self.client.post("/api/predict", json=sample())
        self.assertEqual(r.status_code, 200, r.json)
        self.assertTrue(0 <= r.json["probability"] <= 1)
        self.assertEqual(r.json["above_threshold"], r.json["probability"] >= 0.5)

    def test_tested_and_not_tested_results_are_accepted(self):
        for glucose, a1c in [(None, None), (">300", None), (None, ">8"), ("Norm", "Norm")]:
            with self.subTest(glucose=glucose, a1c=a1c):
                record = {**sample(), "max_glu_serum": glucose, "A1Cresult": a1c}
                r = self.client.post("/api/predict", json=record)
                self.assertEqual(r.status_code, 200)

    def test_more_inpatient_visits_raise_the_score(self):
        low = self.client.post("/api/predict", json=sample()).json["probability"]
        record = {**sample(), "number_inpatient": 8}
        high = self.client.post("/api/predict", json=record).json["probability"]
        self.assertGreater(high, low)

    def test_missing_field_is_rejected(self):
        record = sample()
        del record["age"]
        r = self.client.post("/api/predict", json=record)
        self.assertEqual(r.status_code, 400)
        self.assertIn("age", r.json["errors"])

    def test_bad_values_are_rejected(self):
        for name, bad in [("time_in_hospital", 99), ("time_in_hospital", "4"),
                          ("time_in_hospital", True), ("gender", "X"),
                          ("gender", None), ("not_a_field", 1)]:
            with self.subTest(field=name, value=bad):
                r = self.client.post("/api/predict", json={**sample(), name: bad})
                self.assertEqual(r.status_code, 400)
                self.assertIn(name, r.json["errors"])

    def test_non_json_body_is_rejected(self):
        r = self.client.post("/api/predict", data="hello")
        self.assertEqual(r.status_code, 400)

    def test_cors_allows_only_the_frontend(self):
        ok = self.client.get("/api/health", headers={"Origin": "http://localhost:4200"})
        other = self.client.get("/api/health", headers={"Origin": "http://example.com"})
        self.assertEqual(ok.headers.get("Access-Control-Allow-Origin"), "http://localhost:4200")
        self.assertIsNone(other.headers.get("Access-Control-Allow-Origin"))


if __name__ == "__main__":
    unittest.main()
