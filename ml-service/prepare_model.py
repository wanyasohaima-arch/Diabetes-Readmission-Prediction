"""Package the model already trained by train_all_models.py for the API.

Nothing is retrained here. Run it on a computer that has diabetic_data.csv
and outputs_all/best_model.pkl:

    python ml-service/prepare_model.py

Only the fitted model and summary values are written to backend/model/.
No patient rows are copied.
"""

import csv
import json
import shutil
from pathlib import Path

import pandas as pd

ROOT = Path(__file__).resolve().parent.parent
SOURCE = ROOT / "research" / "outputs_all"
TARGET = Path(__file__).resolve().parent / "model"


def main():
    TARGET.mkdir(exist_ok=True)
    features = json.loads((SOURCE / "feature_columns.json").read_text(encoding="utf-8"))
    best_name = (SOURCE / "best_model_name.txt").read_text(encoding="utf-8").strip()

    with open(SOURCE / "all_models_comparison.csv", newline="", encoding="utf-8") as f:
        row = next(r for r in csv.DictReader(f) if r["Model"] == best_name)

    # keep_default_na=False keeps the text "None" (test not done) as it is.
    df = pd.read_csv(ROOT / "dataset" / "diabetic_data.csv", keep_default_na=False, low_memory=False)
    df = df[df["gender"] != "Unknown/Invalid"]
    df["race"] = df["race"].replace("?", "Unknown")

    fields = []
    for name in features["numeric_cols"]:
        col = pd.to_numeric(df[name])
        fields.append({
            "name": name, "type": "number",
            "min": int(col.min()), "max": int(col.max()), "default": int(col.median()),
        })
    for name in features["categorical_cols"]:
        # Training read "None" as a missing value, so the API uses null for it.
        nullable = bool((df[name] == "None").any())
        most_common = df[name].mode()[0]
        fields.append({
            "name": name, "type": "category",
            "options": features["categorical_options"][name],
            "nullable": nullable,
            "default": None if most_common == "None" else most_common,
        })

    info = {
        "model": best_name,
        "base_rate": round(float((df["readmitted"] == "<30").mean()), 4),
        "test_metrics": {
            "accuracy": float(row["Test Acc"]),
            "precision": float(row["Precision"]),
            "recall": float(row["Recall"]),
            "f1": float(row["F1"]),
            "roc_auc": float(row["ROC-AUC"]),
        },
        "fields": fields,
    }
    (TARGET / "model_info.json").write_text(json.dumps(info, indent=2) + "\n", encoding="utf-8")
    shutil.copyfile(SOURCE / "best_model.pkl", TARGET / "best_model.pkl")
    print(f"Packaged {best_name} with {len(fields)} input fields in {TARGET}")


if __name__ == "__main__":
    main()
