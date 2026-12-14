# Dataset: Diabetes 130-US Hospitals (1999-2008)

`diabetic_data.csv` (19 MB, 101,766 rows, 50 columns) contains de-identified inpatient
encounters of patients with diabetes from 130 US hospitals. It was published by
Strack et al. (2014) and is available from the
[UCI Machine Learning Repository](https://archive.ics.uci.edu/dataset/296/diabetes+130-us+hospitals+for+years+1999-2008)
under the CC BY 4.0 licence.

- **Outcome:** `readmitted` = `<30` (within 30 days), `>30`, or `NO`.
  Every model in this project predicts `<30` (1) against the rest (0); 11.2% of encounters are `<30`.
- **Missing values** are written as `?`. In the lab results `max_glu_serum` and `A1Cresult`,
  `None` means the test was not done.

## Data dictionary

| Column | Type | Meaning |
|---|---|---|
| `encounter_id`, `patient_nbr` | ID | Encounter and patient identifiers (never used as model inputs) |
| `race`, `gender`, `age` | category | Demographics; age in 10-year bands such as `[70-80)` |
| `weight`, `payer_code` | category | Mostly missing; not used |
| `admission_type_id`, `discharge_disposition_id`, `admission_source_id` | code | How the patient was admitted and discharged (IDs 11, 13, 14, 19, 20, 21 mean death or hospice) |
| `time_in_hospital` | 1-14 | Length of stay in days |
| `medical_specialty` | category | Specialty of the admitting physician (about half missing) |
| `num_lab_procedures`, `num_procedures`, `num_medications` | count | Tests, procedures and distinct medications during the stay |
| `number_outpatient`, `number_emergency`, `number_inpatient` | count | Visits in the year before the encounter |
| `diag_1`, `diag_2`, `diag_3` | ICD-9 | Primary, secondary and additional diagnoses |
| `number_diagnoses` | count | Diagnoses recorded |
| `max_glu_serum` | category | Glucose serum test: `None`, `Norm`, `>200`, `>300` |
| `A1Cresult` | category | HbA1c test: `None`, `Norm`, `>7`, `>8` |
| 23 medication columns (`metformin` ... `metformin-pioglitazone`) | category | `No`, `Steady`, `Up` or `Down` (dose change) |
| `change` | category | Any diabetes medication change (`Ch` / `No`) |
| `diabetesMed` | category | Any diabetes medication prescribed (`Yes` / `No`) |
| `readmitted` | target | `<30`, `>30` or `NO` |

## Preprocessing used in this project

| Script | What it does |
|---|---|
| [`../research/train_all_models.py`](../research/train_all_models.py) | Replaces `?` with missing values, drops IDs, `weight`, `payer_code`, `medical_specialty` and the raw ICD-9 codes, removes invalid gender, builds the binary target and trains and compares 12 models (80/20 stratified split). The best model (Hist Gradient Boosting, 41 inputs) is served by `ml-service/`. |
| [`../research/hba1c_by_diagnosis.py`](../research/hba1c_by_diagnosis.py) | Research contribution: first encounter per patient, removes death and hospice discharges (69,970 patients), maps ICD-9 codes to 9 diagnosis groups and measures how much HbA1c information improves prediction overall and per group. |
| [`make_catalog.py`](make_catalog.py) | Picks 12 encounters (one readmitted and one not, for 6 diagnosis groups) as the sample patient catalog served by the PHP backend. |
