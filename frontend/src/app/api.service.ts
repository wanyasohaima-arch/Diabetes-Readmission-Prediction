import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, map, tap } from 'rxjs';
import { ConfigService } from './config.service';
import { ApiError, AuthResult, ModelInfo, PatientRecord, Prediction, User, Value } from './models';

const TOKEN_KEY = 'drp_token';
const USER_KEY = 'drp_user';

/**
 * Calls the PHP backend REST API and keeps the login session.
 */
@Injectable({ providedIn: 'root' })
export class ApiService {
  private readonly http = inject(HttpClient);
  private readonly config = inject(ConfigService);

  readonly token = signal<string | null>(localStorage.getItem(TOKEN_KEY));
  readonly user = signal<User | null>(ApiService.storedUser());
  readonly loggedIn = computed(() => this.token() !== null);

  register(name: string, email: string, password: string): Observable<AuthResult> {
    return this.http
      .post<AuthResult>(this.config.url('/api/auth/register'), { name, email, password })
      .pipe(tap((result) => this.saveSession(result)));
  }

  login(email: string, password: string): Observable<AuthResult> {
    return this.http
      .post<AuthResult>(this.config.url('/api/auth/login'), { email, password })
      .pipe(tap((result) => this.saveSession(result)));
  }

  logout(): void {
    if (this.token()) {
      this.http.post(this.config.url('/api/auth/logout'), {}).subscribe({ error: () => undefined });
    }
    this.clearSession();
  }

  clearSession(): void {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(USER_KEY);
    this.token.set(null);
    this.user.set(null);
  }

  records(): Observable<PatientRecord[]> {
    return this.http
      .get<{ records: PatientRecord[] }>(this.config.url('/api/records'))
      .pipe(map((r) => r.records));
  }

  record(id: number): Observable<PatientRecord> {
    return this.http
      .get<{ record: PatientRecord }>(this.config.url(`/api/records/${id}`))
      .pipe(map((r) => r.record));
  }

  modelInfo(): Observable<ModelInfo> {
    return this.http.get<ModelInfo>(this.config.url('/api/model-info'));
  }

  predict(recordId: number | null, features: Record<string, Value>): Observable<Prediction> {
    const body = recordId === null ? { features } : { record_id: recordId, features };
    return this.http
      .post<{ prediction: Prediction }>(this.config.url('/api/predictions'), body)
      .pipe(map((r) => r.prediction));
  }

  predictions(): Observable<Prediction[]> {
    return this.http
      .get<{ predictions: Prediction[] }>(this.config.url('/api/predictions'))
      .pipe(map((r) => r.predictions));
  }

  static toApiError(error: unknown): ApiError {
    if (error instanceof HttpErrorResponse) {
      const body = (error.error ?? {}) as { message?: string; errors?: Record<string, string> };
      return {
        status: error.status,
        message: body.message ?? (error.status === 0 ? 'Cannot reach the server. Check that the backend is running.' : 'Request failed.'),
        errors: body.errors ?? {},
      };
    }
    return { status: 0, message: 'Something went wrong.', errors: {} };
  }

  private saveSession(result: AuthResult): void {
    localStorage.setItem(TOKEN_KEY, result.token);
    localStorage.setItem(USER_KEY, JSON.stringify(result.user));
    this.token.set(result.token);
    this.user.set(result.user);
  }

  private static storedUser(): User | null {
    try {
      return JSON.parse(localStorage.getItem(USER_KEY) ?? 'null') as User | null;
    } catch {
      return null;
    }
  }
}
