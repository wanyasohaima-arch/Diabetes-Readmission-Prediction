import { Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService } from '../api.service';
import { PatientRecord } from '../models';

@Component({
  selector: 'app-records-page',
  imports: [RouterLink],
  template: `
    <h1>Patient records</h1>
    <p class="muted">Sample de-identified encounters from the Diabetes 130-US Hospitals dataset. Open one to estimate its readmission risk.</p>
    @if (message()) {
      <p class="error" role="alert">{{ message() }}</p>
    } @else if (loading()) {
      <p>Loading records...</p>
    } @else {
      <table>
        <thead>
          <tr><th>Record</th><th>Primary diagnosis</th><th>Days in hospital</th><th>HbA1c</th><th>Actual outcome</th></tr>
        </thead>
        <tbody>
          @for (record of records(); track record.id) {
            <tr>
              <td><a [routerLink]="['/records', record.id]">{{ record.label }}</a></td>
              <td>{{ record.summary.primary_diagnosis_group }}</td>
              <td>{{ record.summary.time_in_hospital }}</td>
              <td>{{ record.summary.a1c_result === 'None' ? 'Not tested' : record.summary.a1c_result }}</td>
              <td>{{ record.summary.actual_outcome }}</td>
            </tr>
          }
        </tbody>
      </table>
    }
  `,
})
export class RecordsPage implements OnInit {
  private readonly api = inject(ApiService);
  protected readonly records = signal<PatientRecord[]>([]);
  protected readonly loading = signal(true);
  protected readonly message = signal('');

  ngOnInit(): void {
    this.api.records().subscribe({
      next: (records) => {
        this.records.set(records);
        this.loading.set(false);
      },
      error: (error: unknown) => this.message.set(ApiService.toApiError(error).message),
    });
  }
}
