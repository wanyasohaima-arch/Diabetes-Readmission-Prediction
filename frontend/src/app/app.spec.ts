import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { App } from './app';

const MODEL_INFO = {
  model: 'Test model',
  base_rate: 0.11,
  threshold: 0.5,
  test_metrics: { accuracy: 0.89, precision: 0.58, recall: 0.01, f1: 0.02, roc_auc: 0.68 },
  fields: [
    { name: 'time_in_hospital', type: 'number', min: 1, max: 14, default: 4 },
    { name: 'A1Cresult', type: 'category', options: ['>7', '>8', 'Norm'], nullable: true, default: null },
    { name: 'insulin', type: 'category', options: ['Down', 'No', 'Steady', 'Up'], nullable: false, default: 'No' },
  ],
};

describe('App', () => {
  let http: HttpTestingController;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  async function loadApp() {
    const fixture = TestBed.createComponent(App);
    fixture.detectChanges();
    http.expectOne('http://localhost:5000/api/model-info').flush(MODEL_INFO);
    await fixture.whenStable();
    fixture.detectChanges();
    return { fixture, page: fixture.nativeElement as HTMLElement };
  }

  it('builds the form from the fields the API returns', async () => {
    const { page } = await loadApp();
    expect(page.querySelector('h1')?.textContent).toContain('Diabetes 30-Day Readmission');
    expect(page.querySelectorAll('.field').length).toBe(3);
  });

  it('sends the values and shows the score with its limits', async () => {
    const { fixture, page } = await loadApp();
    page.querySelector('form')!.dispatchEvent(new Event('submit'));
    const call = http.expectOne('http://localhost:5000/api/predict');
    expect(call.request.method).toBe('POST');
    expect(call.request.body).toEqual({ time_in_hospital: 4, A1Cresult: null, insulin: 'No' });
    call.flush({
      probability: 0.123,
      base_rate: 0.11,
      threshold: 0.5,
      above_threshold: false,
      model: 'Test model',
    });
    await fixture.whenStable();
    fixture.detectChanges();
    expect(page.querySelector('.score')?.textContent).toContain('12.3%');
    expect(page.querySelector('.result .notice')?.textContent).toContain('does not mean low risk');
  });

  it('shows an error when the API cannot be reached', async () => {
    const fixture = TestBed.createComponent(App);
    fixture.detectChanges();
    http.expectOne('http://localhost:5000/api/model-info').error(new ProgressEvent('error'));
    await fixture.whenStable();
    fixture.detectChanges();
    expect((fixture.nativeElement as HTMLElement).textContent).toContain('Unable to connect');
  });
});
