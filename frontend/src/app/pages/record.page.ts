import { DecimalPipe, PercentPipe } from '@angular/common';
import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { forkJoin } from 'rxjs';
import { ApiService } from '../api.service';
import { Field, ModelInfo, PatientRecord, Prediction, Value } from '../models';

const DOSE_OPTIONS = ['No', 'Steady', 'Up', 'Down'];

@Component({
  selector: 'app-record-page',
  imports: [FormsModule, RouterLink, PercentPipe, DecimalPipe],
  templateUrl: './record.page.html',
  styleUrl: './record.page.css',
})
export class RecordPage implements OnInit {
  private readonly api = inject(ApiService);

  /** Route parameter :id, bound by the router. */
  readonly id = input.required<string>();

  protected readonly record = signal<PatientRecord | null>(null);
  protected readonly info = signal<ModelInfo | null>(null);
  protected readonly result = signal<Prediction | null>(null);
  protected readonly fieldErrors = signal<Record<string, string>>({});
  protected readonly message = signal('');
  protected readonly busy = signal(false);
  protected values: Record<string, Value> = {};

  protected readonly groups = computed(() => {
    const fields = this.info()?.fields ?? [];
    const isMedication = (f: Field): boolean =>
      f.type === 'category' && (f.options ?? []).every((o) => DOSE_OPTIONS.includes(o));
    return [
      { title: 'Hospital stay and history', open: true, fields: fields.filter((f) => f.type === 'number') },
      { title: 'Patient and test results', open: true, fields: fields.filter((f) => f.type === 'category' && !isMedication(f)) },
      { title: 'Medications', open: false, fields: fields.filter(isMedication) },
    ];
  });

  ngOnInit(): void {
    forkJoin({ record: this.api.record(Number(this.id())), info: this.api.modelInfo() }).subscribe({
      next: ({ record, info }) => {
        this.values = { ...(record.features ?? {}) };
        this.info.set(info);
        this.record.set(record);
      },
      error: (error: unknown) => this.message.set(ApiService.toApiError(error).message),
    });
  }

  predict(): void {
    const record = this.record();
    if (!record) {
      return;
    }
    this.busy.set(true);
    this.result.set(null);
    this.fieldErrors.set({});
    this.message.set('');
    this.api.predict(record.id, this.values).subscribe({
      next: (prediction) => {
        this.result.set(prediction);
        this.busy.set(false);
      },
      error: (error: unknown) => {
        const apiError = ApiService.toApiError(error);
        this.fieldErrors.set(apiError.errors);
        this.message.set(apiError.message);
        this.busy.set(false);
      },
    });
  }

  label(name: string): string {
    const text = name.replace(/_/g, ' ');
    return text.charAt(0).toUpperCase() + text.slice(1);
  }
}
