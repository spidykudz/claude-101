import { Route, Routes } from 'react-router';
import { AuthProvider } from './dashboard/auth/AuthProvider';
import { LoginForm } from './dashboard/auth/LoginForm';
import { useAuth } from './dashboard/auth/useAuth';
import { AppointmentsPage } from './dashboard/appointments/AppointmentsPage';
import { BillingPage } from './dashboard/billing/BillingPage';
import { AppShell } from './dashboard/layout/AppShell';
import { OverviewPage } from './dashboard/overview/OverviewPage';
import { PatientsPage } from './dashboard/patients/PatientsPage';
import { ReportsPage } from './dashboard/reports/ReportsPage';
import { ROUTES } from './dashboard/routes';
import { NotFoundPage } from './dashboard/ui/NotFoundPage';

/** Login until the API has issued a token, then the shell with the routes of routes.php. */
function Workspace() {
  const { user } = useAuth();

  if (user === null) {
    return <LoginForm />;
  }

  return (
    <AppShell>
      <Routes>
        <Route path={ROUTES.overview} element={<OverviewPage />} />
        <Route path={ROUTES.patients} element={<PatientsPage />} />
        <Route path={ROUTES.appointments} element={<AppointmentsPage />} />
        <Route path={ROUTES.billing} element={<BillingPage />} />
        <Route path={ROUTES.reports} element={<ReportsPage />} />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </AppShell>
  );
}

export default function App() {
  return (
    <AuthProvider>
      <Workspace />
    </AuthProvider>
  );
}
