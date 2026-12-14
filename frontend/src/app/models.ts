export type Value = string | number | null;

export interface User {
  id: number;
  name: string;
  email: string;
  created_at: string;
}

export interface AuthResult {
  user: User;
  token: string;
}

export interface RecordSummary {
  age: string;
  gender: string;
  race: string;
  primary_diagnosis_group: string;
  time_in_hospital: number;
  a1c_result: string;
  insulin: string;
  actual_outcome: string;
}

export interface PatientRecord {
  id: number;
  label: string;
  summary: RecordSummary;
  features?: Record<string, Value>;
}

export interface Field {
  name: string;
  type: 'number' | 'category';
  default: Value;
  min?: number;
  max?: number;
  options?: string[];
  nullable?: boolean;
}

export interface ModelInfo {
  model: string;
  base_rate: number;
  threshold: number;
  test_metrics: { accuracy: number; precision: number; recall: number; f1: number; roc_auc: number };
  fields: Field[];
}

export interface Prediction {
  id: number;
  record_id: number | null;
  record_label: string | null;
  probability: number;
  above_threshold: boolean;
  model: string;
  created_at: string;
  base_rate?: number;
  threshold?: number;
}

export interface ApiError {
  status: number;
  message: string;
  errors: Record<string, string>;
}
