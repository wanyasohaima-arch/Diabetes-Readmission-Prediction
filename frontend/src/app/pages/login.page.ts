import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { Observable } from 'rxjs';
import { ApiService } from '../api.service';
import { AuthResult } from '../models';

@Component({
  selector: 'app-login-page',
  imports: [FormsModule],
  template: `
    <section class="card auth">
      <h1>{{ mode() === 'login' ? 'Log in' : 'Create an account' }}</h1>
      <form (ngSubmit)="submit()" novalidate>
        @if (mode() === 'register') {
          <label for="name">Name</label>
          <input id="name" name="name" [(ngModel)]="name" autocomplete="name" />
          @if (errors()['name']) { <small class="error">{{ errors()['name'] }}</small> }
        }
        <label for="email">Email</label>
        <input id="email" name="email" type="email" [(ngModel)]="email" autocomplete="email" />
        @if (errors()['email']) { <small class="error">{{ errors()['email'] }}</small> }
        <label for="password">Password</label>
        <input id="password" name="password" type="password" [(ngModel)]="password"
               [attr.autocomplete]="mode() === 'login' ? 'current-password' : 'new-password'" />
        @if (errors()['password']) { <small class="error">{{ errors()['password'] }}</small> }
        @if (message()) { <p class="error" role="alert">{{ message() }}</p> }
        <button class="primary" type="submit" [disabled]="busy()">
          {{ mode() === 'login' ? 'Log in' : 'Register' }}
        </button>
      </form>
      <button type="button" class="switch" (click)="toggle()">
        {{ mode() === 'login' ? 'New here? Create an account' : 'Already registered? Log in' }}
      </button>
    </section>
  `,
  styles: `
    .auth { max-width: 420px; margin: 2rem auto; }
    form { display: flex; flex-direction: column; gap: 0.4rem; }
    label { margin-top: 0.5rem; font-weight: 600; }
    button.primary { margin-top: 1rem; }
    .switch { margin-top: 1rem; background: none; border: 0; color: #1f5f99; cursor: pointer; padding: 0; }
  `,
})
export class LoginPage {
  private readonly api = inject(ApiService);
  private readonly router = inject(Router);

  protected readonly mode = signal<'login' | 'register'>('login');
  protected readonly busy = signal(false);
  protected readonly message = signal('');
  protected readonly errors = signal<Record<string, string>>({});
  protected name = '';
  protected email = '';
  protected password = '';

  toggle(): void {
    this.mode.set(this.mode() === 'login' ? 'register' : 'login');
    this.message.set('');
    this.errors.set({});
  }

  submit(): void {
    this.busy.set(true);
    this.message.set('');
    this.errors.set({});
    const request: Observable<AuthResult> =
      this.mode() === 'login'
        ? this.api.login(this.email, this.password)
        : this.api.register(this.name, this.email, this.password);
    request.subscribe({
      next: () => void this.router.navigate(['/records']),
      error: (error: unknown) => {
        const apiError = ApiService.toApiError(error);
        this.message.set(apiError.message);
        this.errors.set(apiError.errors);
        this.busy.set(false);
      },
    });
  }
}
