/**
 * Web page paths of migrated/routes/routes.php (the 'web' table).
 * Kept identical so existing links and bookmarks keep working.
 * The menu in navbar.json points at the same paths.
 */
export const ROUTES = {
  overview: '/',
  patients: '/patients.php',
  appointments: '/appointments.php',
  billing: '/billing.php',
  reports: '/reports.php',
} as const;
