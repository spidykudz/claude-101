<?php
/**
 * MedCare CRM - Route Table (PHP 8.3+)
 *
 * Every URL the application answers is declared here. The gateway
 * (public/gateway.php) answers 404 for any other path.
 *
 * Keys of a route:
 *     methods  allowed HTTP methods (HEAD is accepted wherever GET is)
 *     path     exact path; "{name}" matches a positive whole number
 *     handler  "web": page file in public/
 *              "api": function in routes/api.php
 *     auth     true if a valid JSON Web Token is required (config/jwt.php)
 *
 * The only public routes are the login (it issues the token) and the liveness checks.
 */

declare(strict_types=1);

const ROUTE_API_PREFIX = '/api/v1';

/** Builds one route. */
$route = static fn (array $methods, string $path, string $handler, bool $auth = true): array => [
    'methods' => $methods,
    'path'    => $path,
    'handler' => $handler,
    'auth'    => $auth,
];

$page = ['GET', 'POST'];

return [
    // Existing frontend. URLs and pages are unchanged.
    'web' => [
        // index.php is the login form and the menu, so it is public and checks the token itself.
        $route($page, '/', 'index.php', false),
        $route($page, '/index.php', 'index.php', false),
        $route($page, '/patients.php', 'patients.php'),
        $route($page, '/appointments.php', 'appointments.php'),
        $route($page, '/billing.php', 'billing.php'),
        $route($page, '/reports.php', 'reports.php'),
        $route(['GET'], '/health.php', 'health.php', false),
    ],

    // JSON API.
    'api' => [
        $route(['GET'], ROUTE_API_PREFIX . '/health', 'api_health', false),

        $route(['POST'], ROUTE_API_PREFIX . '/auth/login', 'api_auth_login', false),
        $route(['POST'], ROUTE_API_PREFIX . '/auth/logout', 'api_auth_logout'),
        $route(['GET'], ROUTE_API_PREFIX . '/auth/me', 'api_auth_me'),

        $route(['GET'], ROUTE_API_PREFIX . '/patients', 'api_patients_list'),
        $route(['POST'], ROUTE_API_PREFIX . '/patients', 'api_patients_create'),
        $route(['GET'], ROUTE_API_PREFIX . '/patients/{id}', 'api_patients_show'),

        $route(['GET'], ROUTE_API_PREFIX . '/appointments', 'api_appointments_list'),
        $route(['POST'], ROUTE_API_PREFIX . '/appointments', 'api_appointments_create'),

        $route(['GET'], ROUTE_API_PREFIX . '/invoices', 'api_invoices_list'),
        $route(['POST'], ROUTE_API_PREFIX . '/invoices/preview', 'api_invoices_preview'),
        $route(['POST'], ROUTE_API_PREFIX . '/invoices/{id}/payments', 'api_payments_create'),

        $route(['GET'], ROUTE_API_PREFIX . '/reports/revenue', 'api_reports_revenue'),
    ],
];
