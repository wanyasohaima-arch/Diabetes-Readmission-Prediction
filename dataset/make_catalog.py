"""Build the sample patient catalog used by the PHP backend.

Picks 12 de-identified encounters from diabetic_data.csv (a mix of diagnosis
groups, with and without 30-day readmission) and writes them in the format the
ML service expects to backend-php/data/catalog.json.

    python dataset/make_catalog.py
"""

import json
from pathlib import Path

import pandas as pd

ROOT = Path(__file__).resolve().parent.parent
FIELDS = json.loads((ROOT / "ml-service" / "model" / "model_info.json").read_text(encoding="utf-8"))["fields"]
OUT = ROOT / "backend-php" / "data" / "catalog.json"


def diagnosis_group(code):
    """ICD-9 groups used by Strack et al. (2014)."""
    if not isinstance(code, str) or code in ("", "?") or code.startswith(("V", "E")):
        return "Other"
    value = float(code)
    if 390 <= value <= 459 or int(value) == 785:
        return "Circulatory"
    if 460 <= value <= 519 or int(value) == 786:
        return "Respiratory"
    if 520 <= value <= 579 or int(value) == 787:
        return "Digestive"
    if int(value) == 250:
        return "Diabetes"
    if 800 <= value <= 999:
        return "Injury"
    if 710 <= value <= 739:
        return "Musculoskeletal"
    if 580 <= value <= 629 or int(value) == 788:
        return "Genitourinary"
    if 140 <= value <= 239:
        return "Neoplasms"
    return "Other"


def to_features(row):
    features = {}
    for field in FIELDS:
        value = row[field["name"]]
        if field["type"] == "number":
            features[field["name"]] = int(value)
        elif value == "None" and field.get("nullable"):
            features[field["name"]] = None
        else:
            features[field["name"]] = str(value)
    return features


def main():
    df = pd.read_csv(ROOT / "dataset" / "diabetic_data.csv", keep_default_na=False, low_memory=False)
    df = df[(df["gender"] != "Unknown/Invalid") & (df["race"] != "?")]
    df["group"] = df["diag_1"].map(diagnosis_group)
    df["readmitted_30"] = df["readmitted"] == "<30"

    picks = []
    for group in ["Circulatory", "Diabetes", "Respiratory", "Digestive", "Injury", "Other"]:
        for readmitted in (True, False):
            subset = df[(df["group"] == group) & (df["readmitted_30"] == readmitted)]
            picks.append(subset.sample(1, random_state=7).iloc[0])

    records = []
    for i, row in enumerate(picks, start=1):
        options = {f["name"]: f for f in FIELDS}
        if any(row[n] not in f["options"] and not (row[n] == "None" and f.get("nullable"))
               for n, f in options.items() if f["type"] == "category"):
            continue
        records.append({
            "id": i,
            "label": f"Patient {i:02d}: {row['gender']}, age {row['age'].strip('[)')}, {row['group'].lower()}",
            "summary": {
                "age": row["age"], "gender": row["gender"], "race": row["race"],
                "primary_diagnosis_group": row["group"],
                "time_in_hospital": int(row["time_in_hospital"]),
                "a1c_result": row["A1Cresult"], "insulin": row["insulin"],
                "actual_outcome": "Readmitted within 30 days" if row["readmitted_30"] else "Not readmitted within 30 days",
            },
            "features": to_features(row),
        })
    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text(json.dumps(records, indent=2) + "\n", encoding="utf-8")
    print(f"Wrote {len(records)} records to {OUT}")


if __name__ == "__main__":
    main()
