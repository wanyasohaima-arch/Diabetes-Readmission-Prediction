import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { ConfigService } from '../config.service';
import { LoginPage } from './login.page';
import { RecordsPage } from './records.page';

const API = 'http://api.test';

describe('Pages', () => {
  let http: HttpTestingController;

  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({
      imports: [LoginPage, RecordsPage],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    TestBed.inject(ConfigService).apiBaseUrl = API;
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('shows the field errors returned by the API on the register form', async () => {
    const fixture = TestBed.createComponent(LoginPage);
    fixture.detectChanges();
    const page = fixture.nativeElement as HTMLElement;

    (page.querySelector('button.switch') as HTMLButtonElement).click();
    fixture.detectChanges();
    expect(page.querySelector('h1')?.textContent).toContain('Create an account');

    page.querySelector('form')!.dispatchEvent(new Event('submit'));
    http.expectOne(`${API}/api/auth/register`).flush(
      { message: 'Please correct the marked fields.', errors: { email: 'Enter a valid email address.' } },
      { status: 422, statusText: 'Unprocessable Entity' },
    );
    await fixture.whenStable();
    fixture.detectChanges();

    expect(page.textContent).toContain('Enter a valid email address.');
  });

  it('lists the patient records from the API', async () => {
    const fixture = TestBed.createComponent(RecordsPage);
    fixture.detectChanges();
    http.expectOne(`${API}/api/records`).flush({
      records: [{
        id: 1, label: 'Patient 01', summary: {
          age: '[70-80)', gender: 'Female', race: 'Caucasian', primary_diagnosis_group: 'Circulatory',
          time_in_hospital: 3, a1c_result: 'None', insulin: 'No', actual_outcome: 'Not readmitted within 30 days',
        },
      }],
    });
    await fixture.whenStable();
    fixture.detectChanges();
    const page = fixture.nativeElement as HTMLElement;

    expect(page.querySelectorAll('tbody tr').length).toBe(1);
    expect(page.textContent).toContain('Patient 01');
    expect(page.textContent).toContain('Not tested');
  });
});
