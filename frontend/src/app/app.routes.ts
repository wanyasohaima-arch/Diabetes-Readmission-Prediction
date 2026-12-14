import { Routes } from '@angular/router';
import { authGuard } from './auth';
import { HistoryPage } from './pages/history.page';
import { LoginPage } from './pages/login.page';
import { RecordPage } from './pages/record.page';
import { RecordsPage } from './pages/records.page';

export const routes: Routes = [
  { path: '', pathMatch: 'full', redirectTo: 'records' },
  { path: 'login', component: LoginPage, title: 'Log in' },
  { path: 'records', component: RecordsPage, canActivate: [authGuard], title: 'Patient records' },
  { path: 'records/:id', component: RecordPage, canActivate: [authGuard], title: 'Patient record' },
  { path: 'history', component: HistoryPage, canActivate: [authGuard], title: 'My predictions' },
  { path: '**', redirectTo: 'records' },
];
