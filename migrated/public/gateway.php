<?php
/**
 * MedCare CRM - API Gateway Entry Point (PHP 8.3+)
 *
 * Apache sends every request here (docker/apache-gateway.conf). Only the routes
 * declared in routes/routes.php are answered:
 *     /api/...   JSON API (routes/api.php)
 *     others     the existing frontend pages in this folder, unchanged
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/gateway.php';

$gatewayRoutes = require __DIR__ . '/../routes/routes.php';
$gatewayPath   = gateway_path();

if (gateway_is_api_path($gatewayPath)) {
    require_once __DIR__ . '/../routes/api.php';
    gateway_handle_api($gatewayRoutes['api'], $gatewayPath);
    exit;
}

$gatewayMatch = gateway_match($gatewayRoutes['web'], (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $gatewayPath);

if ($gatewayMatch['route'] === null) {
    if ($gatewayMatch['allowed'] !== []) {
        header('Allow: ' . implode(', ', $gatewayMatch['allowed']));
        http_response_code(405);
        exit('Method not allowed.');
    }

    http_response_code(404);
    exit('Page not found.');
}

if ($gatewayMatch['route']['auth']) {
    // Redirects to the login page without a valid token.
    require_login();
}

// Included at the top level, so that the page runs in the same scope as when served directly.
require __DIR__ . '/' . $gatewayMatch['route']['handler'];
