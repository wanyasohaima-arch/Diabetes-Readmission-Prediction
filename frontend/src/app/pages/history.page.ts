import { DatePipe, PercentPipe } from '@angular/common';
import { Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService } from '../api.service';
import { Prediction } from '../models';

@Component({
  selector: 'app-history-page',
  imports: [RouterLink, PercentPipe, DatePipe],
  template: `
    <h1>My predictions</h1>
    @if (message()) {
      <p class="error" role="alert">{{ message() }}</p>
    } @else if (predictions().length === 0) {
      <p class="muted">No predictions yet. Open a <a routerLink="/records">patient record</a> to make one.</p>
    } @else {
      <table>
        <thead><tr><th>#</th><th>Record</th><th>Risk</th><th>Model</th><th>Date</th></tr></thead>
        <tbody>
          @for (p of predictions(); track p.id) {
            <tr>
              <td>{{ p.id }}</td>
              <td>
                @if (p.record_id !== null) {
                  <a [routerLink]="['/records', p.record_id]">{{ p.record_label }}</a>
                } @else { Custom values }
              </td>
              <td>{{ p.probability | percent: '1.1-1' }}</td>
              <td>{{ p.model }}</td>
              <td>{{ p.created_at | date: 'medium' }}</td>
            </tr>
          }
        </tbody>
      </table>
    }
  `,
})
export class HistoryPage implements OnInit {
  private readonly api = inject(ApiService);
  protected readonly predictions = signal<Prediction[]>([]);
  protected readonly message = signal('');

  ngOnInit(): void {
    this.api.predictions().subscribe({
      next: (predictions) => this.predictions.set(predictions),
      error: (error: unknown) => this.message.set(ApiService.toApiError(error).message),
    });
  }
}
