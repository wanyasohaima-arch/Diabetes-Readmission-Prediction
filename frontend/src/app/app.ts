import { DecimalPipe, PercentPipe } from '@angular/common';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, computed, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';

type Value = string | number | null;

interface Field {
  name: string;
  type: 'number' | 'category';
  default: Value;
  min?: number;
  max?: number;
  options?: string[];
  nullable?: boolean;
}

interface ModelInfo {
  model: string;
  base_rate: number;
  threshold: number;
  test_metrics: { accuracy: number; precision: number; recall: number; f1: number; roc_auc: number };
  fields: Field[];
}

interface Prediction {
  probability: number;
  base_rate: number;
  threshold: number;
  above_threshold: boolean;
  model: string;
}

const API_URL = 'http://localhost:5000/api';
const DOSE_OPTIONS = ['No', 'Steady', 'Up', 'Down'];

@Component({
  imports: [DecimalPipe, FormsModule, PercentPipe],
  selector: 'app-root',
  styleUrl: './app.css',
  templateUrl: './app.html',
})
export class App implements OnInit {
  protected readonly info = signal<ModelInfo | null>(null);
  protected readonly result = signal<Prediction | null>(null);
  protected readonly fieldErrors = signal<Record<string, string>>({});
  protected readonly message = signal('');
  protected readonly loading = signal(false);
  protected values: Record<string, Value> = {};

  // Medication fields only use dose-change options, so they get their own group.
  protected readonly groups = computed(() => {
    const fields = this.info()?.fields ?? [];
    const isMedication = (f: Field) =>
      f.type === 'category' && (f.options ?? []).every((o) => DOSE_OPTIONS.includes(o));
    return [
      { title: 'Hospital stay and history', open: true, fields: fields.filter((f) => f.type === 'number') },
      {
        title: 'Patient and test results',
        open: true,
        fields: fields.filter((f) => f.type === 'category' && !isMedication(f)),
      },
      { title: 'Medications', open: false, fields: fields.filter(isMedication) },
    ];
  });

  constructor(private http: HttpClient) {}

  ngOnInit() {
    this.loadModelInfo();
  }

  loadModelInfo() {
    this.message.set('');
    this.http.get<ModelInfo>(`${API_URL}/model-info`).subscribe({
      next: (info) => {
        this.values = Object.fromEntries(info.fields.map((f) => [f.name, f.default]));
        this.info.set(info);
      },
      error: () =>
        this.message.set('Unable to connect to the Flask API. Check that it is running on port 5000.'),
    });
  }

  predict() {
    this.loading.set(true);
    this.result.set(null);
    this.fieldErrors.set({});
    this.message.set('');
    this.http.post<Prediction>(`${API_URL}/predict`, this.values).subscribe({
      next: (prediction) => {
        this.result.set(prediction);
        this.loading.set(false);
      },
      error: (error: HttpErrorResponse) => {
        this.loading.set(false);
        if (error.status === 400 && error.error?.errors) {
          this.fieldErrors.set(error.error.errors);
          this.message.set('Please correct the marked fields.');
        } else {
          this.message.set('The prediction request failed. Check that the Flask API is running.');
        }
      },
    });
  }

  label(name: string) {
    const text = name.replace(/_/g, ' ');
    return text.charAt(0).toUpperCase() + text.slice(1);
  }
}
