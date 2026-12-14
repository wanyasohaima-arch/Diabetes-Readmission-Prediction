import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { ApiService } from './api.service';

/** Adds the login token to API requests, and logs out when the server rejects it. */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const api = inject(ApiService);
  const router = inject(Router);
  const token = api.token();
  const isApi = req.url.includes('/api/');
  const request = token && isApi ? req.clone({ setHeaders: { Authorization: `Bearer ${token}` } }) : req;

  return next(request).pipe(
    catchError((error: unknown) => {
      if (error instanceof HttpErrorResponse && error.status === 401 && token && !req.url.includes('/api/auth/')) {
        api.clearSession();
        void router.navigate(['/login']);
      }
      return throwError(() => error);
    }),
  );
};

/** Sends visitors who are not logged in to the login page. */
export const authGuard: CanActivateFn = () => {
  const api = inject(ApiService);
  return api.loggedIn() ? true : inject(Router).createUrlTree(['/login']);
};
