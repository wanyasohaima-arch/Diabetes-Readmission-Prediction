import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';

/**
 * Runtime settings from /config.json. In Docker the frontend container writes
 * this file at start-up from the API_BASE_URL environment variable, so the same
 * image works locally and on AWS.
 */
@Injectable({ providedIn: 'root' })
export class ConfigService {
  private readonly http = inject(HttpClient);
  apiBaseUrl = '';

  async load(): Promise<void> {
    try {
      const config = await firstValueFrom(this.http.get<{ apiBaseUrl?: string }>('/config.json'));
      this.apiBaseUrl = (config.apiBaseUrl ?? '').replace(/\/+$/, '');
    } catch {
      this.apiBaseUrl = '';
    }
  }

  url(path: string): string {
    return `${this.apiBaseUrl}${path}`;
  }
}
