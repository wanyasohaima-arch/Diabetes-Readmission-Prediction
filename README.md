# Diabetes 30-Day Readmission Prediction

## Project Description
This project uses machine learning to predict whether a diabetic
patient will be readmitted to the hospital within 30 days.

## Dataset
Diabetes 130-US Hospitals for Years 1999-2008 (UCI Machine Learning Repository)
Link: https://archive.ics.uci.edu/dataset/296/diabetes+130-us+hospitals+for+years+1999-2008

The dataset is not included in this repository.
Download it and place diabetic_data.csv in the project folder.

## Algorithms
- Logistic Regression
- Decision Tree
- Random Forest
- Extra Trees
- AdaBoost
- Gradient Boosting
- Hist Gradient Boosting
- K-Nearest Neighbors
- Naive Bayes
- Linear SVM
- LDA
- Neural Network (MLP)

## Evaluation Metrics
- Accuracy
- Precision
- Recall
- F1-score
- ROC-AUC
- Confusion Matrix

## Project Files
- train_models.py: trains Logistic Regression and Random Forest
- train_all_models.py: trains and compares all 12 models
- outputs/: results of the first script
- outputs_all/: results and charts of the second script
- requirements.txt: Python packages needed

## How to Run
1. Install Python.
2. Install the packages:
   pip install -r requirements.txt
3. Put diabetic_data.csv in the project folder.
4. Run:
   python train_all_models.py

## Web App, Docker and CI
Research and teaching use only. Not for clinical use.

- frontend/: Angular form (http://localhost:4200)
- backend/: Flask API (http://localhost:5000) that loads the saved Hist Gradient Boosting model
- compose.yaml: builds and runs both services

The browser sends the form as JSON to POST /api/predict, and the API returns a score.
Other routes: GET /api/health and GET /api/model-info.

### Run with Docker
```
docker compose up --build -d
docker compose ps
docker compose down
```

### Run locally
Backend (Python 3.11 or 3.12):
```
python -m venv backend/venv
backend\venv\Scripts\python.exe -m pip install -r backend/requirements.txt
backend\venv\Scripts\python.exe backend/app.py
```
Frontend (Node 26):
```
cd frontend
npm ci
npm start
```

### Tests
```
backend\venv\Scripts\python.exe -m unittest discover -s backend/tests -v
cd frontend
npm test -- --watch=false
```

### Model file
backend/model/ has the fitted model and summary values, but no patient rows.
After retraining, run `python backend/prepare_model.py` to update it. This needs diabetic_data.csv.

### CI
- python-test.yml: runs the original unit tests
- docker-ci.yml: tests the API and frontend, builds both images, starts them and makes one test prediction

A passing build shows that the images build and start. It does not show that the model is accurate.

## Results
The data is imbalanced: only about 11% of patients are readmitted within 30 days.
- 11 of 12 models reach about 88.8% accuracy on the 20% test set.
- Best ROC-AUC: Hist Gradient Boosting (0.68).
- Recall for readmitted patients is very low for most models.
- Train and test accuracy are almost equal, so there is no overfitting.
Full table: outputs_all/all_models_comparison.csv

## Contributors
- Original author: Wanya
- Collaborator: (add your partner's name later)