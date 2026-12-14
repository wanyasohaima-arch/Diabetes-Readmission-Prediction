"""Does HbA1c information improve 30-day readmission prediction, and does the
gain differ by primary diagnosis group?

Run from the project root (needs data/diabetic_data.csv):
    python research/hba1c_by_diagnosis.py

Results are written to research/hba1c_results/.
"""
import json
import time
import warnings
from pathlib import Path

import numpy as np
import pandas as pd
from scipy import stats
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import HistGradientBoostingClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import log_loss, roc_auc_score
from sklearn.model_selection import StratifiedKFold
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder, OrdinalEncoder, StandardScaler

warnings.filterwarnings("ignore", category=UserWarning)
ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "research" / "hba1c_results"
OUT.mkdir(parents=True, exist_ok=True)
SEED = 42
N_BOOT = 1000
N_REPEATS = 5

DRUGS = ["metformin", "repaglinide", "nateglinide", "chlorpropamide", "glimepiride",
         "acetohexamide", "glipizide", "glyburide", "tolbutamide", "pioglitazone",
         "rosiglitazone", "acarbose", "miglitol", "troglitazone", "tolazamide", "examide",
         "citoglipton", "insulin", "glyburide-metformin", "glipizide-metformin",
         "glimepiride-pioglitazone", "metformin-rosiglitazone", "metformin-pioglitazone"]
# Discharge codes for death or hospice, excluded as in Strack et al. (2014).
EXCLUDED_DISCHARGE = [11, 13, 14, 19, 20, 21]
GROUP_ORDER = ["Circulatory", "Diabetes", "Respiratory", "Digestive", "Injury",
               "Musculoskeletal", "Genitourinary", "Neoplasms", "Other"]


def diagnosis_group(code):
    """Map an ICD-9 code to the diagnosis groups used by Strack et al. (2014)."""
    if pd.isna(code):
        return "Other"
    code = str(code)
    if code.startswith(("V", "E")):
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


def load_cohort():
    raw = pd.read_csv(ROOT / "dataset" / "diabetic_data.csv", na_values=["?"], low_memory=False)
    flow = {"all_encounters": len(raw), "all_patients": int(raw["patient_nbr"].nunique())}
    df = raw.sort_values("encounter_id").drop_duplicates("patient_nbr", keep="first")
    flow["first_encounter_per_patient"] = len(df)
    df = df[~df["discharge_disposition_id"].isin(EXCLUDED_DISCHARGE)]
    flow["after_death_hospice_exclusion"] = len(df)
    df = df[df["gender"] != "Unknown/Invalid"].copy()
    flow["final_cohort"] = len(df)

    df["target"] = (df["readmitted"] == "<30").astype(int)
    for col in ("diag_1", "diag_2", "diag_3"):
        df[col + "_group"] = df[col].map(diagnosis_group)
    # pandas reads the text "None" as missing, which here means "not measured".
    df["A1Cresult"] = df["A1Cresult"].fillna("Not measured")
    df["max_glu_serum"] = df["max_glu_serum"].fillna("Not measured")
    top = df["medical_specialty"].value_counts().index[:10]
    df["specialty"] = np.where(df["medical_specialty"].isin(top), df["medical_specialty"],
                               np.where(df["medical_specialty"].isna(), "Missing", "Other"))
    for col in ("admission_type_id", "discharge_disposition_id", "admission_source_id"):
        df[col] = df[col].astype(str)
    df["race"] = df["race"].fillna("Missing")
    return df.reset_index(drop=True), flow


NUMERIC = ["time_in_hospital", "num_lab_procedures", "num_procedures", "num_medications",
           "number_outpatient", "number_emergency", "number_inpatient", "number_diagnoses"]
BASE_CATEGORICAL = (["race", "gender", "age", "admission_type_id", "discharge_disposition_id",
                     "admission_source_id", "specialty", "diag_1_group", "diag_2_group",
                     "diag_3_group", "max_glu_serum", "change", "diabetesMed"] + DRUGS)
HBA1C = ["A1Cresult"]


def make_model(kind, categorical):
    if kind == "LR":
        pre = ColumnTransformer([
            ("num", StandardScaler(), NUMERIC),
            ("cat", OneHotEncoder(handle_unknown="ignore", min_frequency=20), categorical)])
        clf = LogisticRegression(max_iter=3000, C=1.0)
        return Pipeline([("pre", pre), ("clf", clf)])
    pre = ColumnTransformer([
        ("num", "passthrough", NUMERIC),
        ("cat", OrdinalEncoder(handle_unknown="use_encoded_value", unknown_value=-1,
                               encoded_missing_value=-1), categorical)])
    n_num = len(NUMERIC)
    mask = [False] * n_num + [True] * len(categorical)
    clf = HistGradientBoostingClassifier(learning_rate=0.05, max_iter=300, max_leaf_nodes=31,
                                         categorical_features=mask, early_stopping=False,
                                         random_state=SEED)
    return Pipeline([("pre", pre), ("clf", clf)])


def out_of_fold(df, kind, categorical, seed):
    X, y = df[NUMERIC + categorical], df["target"].to_numpy()
    pred = np.zeros(len(df))
    for train, test in StratifiedKFold(5, shuffle=True, random_state=seed).split(X, y):
        model = make_model(kind, categorical).fit(X.iloc[train], y[train])
        pred[test] = model.predict_proba(X.iloc[test])[:, 1]
    return pred


def fast_auc(y, score):
    """ROC-AUC from ranks (equal to roc_auc_score, with ties averaged)."""
    n_pos = y.sum()
    n_neg = len(y) - n_pos
    if n_pos == 0 or n_neg == 0:
        return np.nan
    ranks = stats.rankdata(score)
    return (ranks[y == 1].sum() - n_pos * (n_pos + 1) / 2) / (n_pos * n_neg)


def paired_bootstrap(y, base, full, rng):
    """Bootstrap the AUC difference (full - base) by resampling patients."""
    n = len(y)
    diffs = np.empty(N_BOOT)
    for b in range(N_BOOT):
        i = rng.integers(0, n, n)
        diffs[b] = fast_auc(y[i], full[i]) - fast_auc(y[i], base[i])
    diffs = diffs[~np.isnan(diffs)]
    return np.percentile(diffs, [2.5, 97.5]), diffs.std(ddof=1), (diffs <= 0).mean()


def compare(df, y, base, full, rng):
    rows = []
    groups = [("All patients", np.ones(len(df), bool))]
    groups += [(g, (df["diag_1_group"] == g).to_numpy()) for g in GROUP_ORDER]
    for name, m in groups:
        yy, bb, ff = y[m], base[m], full[m]
        auc_b, auc_f = roc_auc_score(yy, bb), roc_auc_score(yy, ff)
        ci, se, p_le0 = paired_bootstrap(yy, bb, ff, rng)
        rows.append({
            "group": name, "n": int(m.sum()), "readmitted": int(yy.sum()),
            "readmit_rate": yy.mean(),
            "tested_rate": (df.loc[m, "A1Cresult"] != "Not measured").mean(),
            "auc_base": auc_b, "auc_full": auc_f, "delta_auc": auc_f - auc_b,
            "ci_low": ci[0], "ci_high": ci[1], "se": se, "p_one_sided": p_le0,
            "logloss_base": log_loss(yy, bb), "logloss_full": log_loss(yy, ff),
        })
    table = pd.DataFrame(rows)
    sub = table[table["group"] != "All patients"]
    w = 1 / sub["se"] ** 2
    pooled = (w * sub["delta_auc"]).sum() / w.sum()
    q = (w * (sub["delta_auc"] - pooled) ** 2).sum()
    k = len(sub)
    heterogeneity = {"Q": q, "df": k - 1, "p": 1 - stats.chi2.cdf(q, k - 1),
                     "I2": max(0.0, (q - (k - 1)) / q) if q > 0 else 0.0}
    return table, heterogeneity


def crude_rates(df):
    rows = []
    for g in ["All patients"] + GROUP_ORDER:
        d = df if g == "All patients" else df[df["diag_1_group"] == g]
        tested = d["A1Cresult"] != "Not measured"
        rows.append({"group": g, "n": len(d), "tested_rate": tested.mean(),
                     "readmit_tested": d.loc[tested, "target"].mean(),
                     "readmit_not_tested": d.loc[~tested, "target"].mean()})
    return pd.DataFrame(rows)


def shap_by_group(df):
    try:
        import shap
    except ImportError:
        return None
    categorical = BASE_CATEGORICAL + HBA1C
    model = make_model("HGB", categorical).fit(df[NUMERIC + categorical], df["target"])
    sample = df.sample(10000, random_state=SEED)
    Xt = model.named_steps["pre"].transform(sample[NUMERIC + categorical])
    values = shap.TreeExplainer(model.named_steps["clf"]).shap_values(Xt)
    values = values[1] if isinstance(values, list) else values
    a1c_col = len(NUMERIC) + categorical.index("A1Cresult")
    a1c = np.abs(values[:, a1c_col])
    total = np.abs(values).sum(axis=1)
    rows = []
    for g in ["All patients"] + GROUP_ORDER:
        m = np.ones(len(sample), bool) if g == "All patients" else \
            (sample["diag_1_group"] == g).to_numpy()
        rank = int((np.abs(values[m]).mean(axis=0) > a1c[m].mean()).sum()) + 1
        rows.append({"group": g, "n_sample": int(m.sum()), "mean_abs_shap_a1c": a1c[m].mean(),
                     "share_of_total": a1c[m].sum() / total[m].sum(),
                     "rank_among_features": rank, "n_features": values.shape[1]})
    return pd.DataFrame(rows)


def main():
    start = time.time()
    df, flow = load_cohort()
    y = df["target"].to_numpy()
    print("Cohort:", flow, "readmission rate", round(y.mean(), 4))
    results = {"flow": flow, "readmit_rate": y.mean(), "models": {}}
    rng = np.random.default_rng(SEED)
    crude_rates(df).to_csv(OUT / "crude_rates.csv", index=False)

    for kind in ("LR", "HGB"):
        base = out_of_fold(df, kind, BASE_CATEGORICAL, SEED)
        full = out_of_fold(df, kind, BASE_CATEGORICAL + HBA1C, SEED)
        table, het = compare(df, y, base, full, rng)
        table.to_csv(OUT / f"delta_auc_{kind}.csv", index=False)
        repeats = []
        for r in range(1, N_REPEATS):
            b = out_of_fold(df, kind, BASE_CATEGORICAL, SEED + r)
            f = out_of_fold(df, kind, BASE_CATEGORICAL + HBA1C, SEED + r)
            repeats.append(roc_auc_score(y, f) - roc_auc_score(y, b))
        overall = table.iloc[0]
        results["models"][kind] = {
            "overall": overall.to_dict(), "heterogeneity": het,
            "repeat_deltas": [overall["delta_auc"]] + repeats,
        }
        print(f"{kind}: AUC {overall['auc_base']:.4f} -> {overall['auc_full']:.4f} "
              f"(delta {overall['delta_auc']:+.4f}, 95% CI {overall['ci_low']:+.4f} to "
              f"{overall['ci_high']:+.4f}); heterogeneity Q={het['Q']:.2f}, p={het['p']:.3f}")
        print(table[["group", "n", "tested_rate", "auc_base", "delta_auc", "ci_low",
                     "ci_high"]].round(4).to_string(index=False))

    shap_table = shap_by_group(df)
    if shap_table is not None:
        shap_table.to_csv(OUT / "shap_a1c_by_group.csv", index=False)
        print(shap_table.round(5).to_string(index=False))
    results["runtime_seconds"] = round(time.time() - start, 1)
    (OUT / "summary.json").write_text(json.dumps(results, indent=2, default=float),
                                      encoding="utf-8")
    print("Done in", results["runtime_seconds"], "s")


if __name__ == "__main__":
    main()
