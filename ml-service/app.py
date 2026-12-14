"""Internal ML inference service for the diabetes 30-day readmission model.

Only the PHP backend calls this service, over the private Docker network.
It is not published to the host, so it needs no CORS. Research use only.
"""

import json
import os
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
from flask import Flask, jsonify, request

MODEL_DIR = Path(os.environ.get("MODEL_DIR", Path(__file__).resolve().parent / "model"))
THRESHOLD = 0.5  # the same cut-off predict() used in the evaluation

info = json.loads((MODEL_DIR / "model_info.json").read_text(encoding="utf-8"))
model = joblib.load(MODEL_DIR / "best_model.pkl")
FIELDS = info["fields"]

app = Flask(__name__)


def validate(data):
    """Return (clean_values, errors) for one patient record."""
    if not isinstance(data, dict):
        return {}, {"body": "Send a JSON object with the patient fields."}

    clean, errors = {}, {}
    known = {f["name"] for f in FIELDS}
    for name in data:
        if name not in known:
            errors[name] = "Unknown field."

    for field in FIELDS:
        name = field["name"]
        if name not in data:
            errors[name] = "This field is required."
            continue
        value = data[name]
        if field["type"] == "number":
            if isinstance(value, bool) or not isinstance(value, int):
                errors[name] = "Must be a whole number."
            elif not field["min"] <= value <= field["max"]:
                errors[name] = f"Must be between {field['min']} and {field['max']}."
            else:
                clean[name] = value
        elif value is None and field["nullable"]:
            clean[name] = np.nan  # test not done: missing, as in training
        elif not isinstance(value, str) or value not in field["options"]:
            errors[name] = "Must be one of the listed options."
        else:
            clean[name] = value
    return clean, errors


@app.route("/")
def home():
    return jsonify({"message": "Diabetes Readmission API", "status": "success"})


@app.route("/api/health")
def health():
    return jsonify({"status": "ok", "model": info["model"]})


@app.route("/api/model-info")
def model_info():
    return jsonify({**info, "threshold": THRESHOLD})


@app.route("/api/predict", methods=["POST"])
def predict():
    clean, errors = validate(request.get_json(silent=True))
    if errors:
        return jsonify({"status": "error", "errors": errors}), 400

    row = pd.DataFrame([clean], columns=[f["name"] for f in FIELDS])
    # With a single row, a missing test result would make its column numeric.
    # Text columns must stay text (with missing values), as they were in training.
    row = row.astype({f["name"]: "str" for f in FIELDS if f["type"] == "category"})
    probability = float(model.predict_proba(row)[0, 1])
    return jsonify({
        "status": "success",
        "probability": round(probability, 4),
        "base_rate": info["base_rate"],
        "threshold": THRESHOLD,
        "above_threshold": probability >= THRESHOLD,
        "model": info["model"],
    })


if __name__ == "__main__":
    # Local development only. The Docker image runs the app with gunicorn.
    app.run(host="127.0.0.1", port=5000)
