import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { ApiService } from './api.service';
import { authInterceptor } from './auth';
import { ConfigService } from './config.service';

const API = 'http://api.test';

describe('ApiService', () => {
  let api: ApiService;
  let http: HttpTestingController;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        // The interceptor sends users to /login after a 401, so the test router needs a route for it.
        provideRouter([{ path: '**', children: [] }]),
        provideHttpClient(withInterceptors([authInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    TestBed.inject(ConfigService).apiBaseUrl = API;
    api = TestBed.inject(ApiService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('stores the session after login and sends the token on later requests', () => {
    api.login('a@example.com', 'password1').subscribe();
    const login = http.expectOne(`${API}/api/auth/login`);
    expect(login.request.body).toEqual({ email: 'a@example.com', password: 'password1' });
    login.flush({ token: 'f'.repeat(64), user: { id: 1, name: 'A', email: 'a@example.com', created_at: '' } });

    expect(api.loggedIn()).toBe(true);
    expect(localStorage.getItem('drp_token')).toBe('f'.repeat(64));

    api.records().subscribe();
    const records = http.expectOne(`${API}/api/records`);
    expect(records.request.headers.get('Authorization')).toBe(`Bearer ${'f'.repeat(64)}`);
    records.flush({ records: [] });
  });

  it('sends the record id and edited values when predicting', () => {
    api.predict(3, { time_in_hospital: 5 }).subscribe((p) => expect(p.probability).toBe(0.2));
    const req = http.expectOne(`${API}/api/predictions`);
    expect(req.request.body).toEqual({ record_id: 3, features: { time_in_hospital: 5 } });
    req.flush({ prediction: { id: 1, probability: 0.2 } });
  });

  it('clears the session when the server answers 401', () => {
    localStorage.setItem('drp_token', 'a'.repeat(64));
    api.token.set('a'.repeat(64));

    api.predictions().subscribe({ error: () => undefined });
    http.expectOne(`${API}/api/predictions`).flush({ message: 'Please log in.' }, { status: 401, statusText: 'Unauthorized' });

    expect(api.loggedIn()).toBe(false);
    expect(localStorage.getItem('drp_token')).toBeNull();
  });

  it('turns HTTP errors into readable messages', () => {
    api.login('a@example.com', 'bad').subscribe({
      error: (error: unknown) => {
        const apiError = ApiService.toApiError(error);
        expect(apiError.status).toBe(401);
        expect(apiError.message).toBe('Email or password is incorrect.');
      },
    });
    http.expectOne(`${API}/api/auth/login`).flush(
      { message: 'Email or password is incorrect.' },
      { status: 401, statusText: 'Unauthorized' },
    );
  });
});
