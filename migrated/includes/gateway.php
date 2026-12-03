<?php
/**
 * MedCare CRM - API Gateway Core (PHP 8.3+)
 *
 * Matches a request against routes/routes.php, authenticates it and, for API
 * routes, calls the handler in routes/api.php and sends the JSON response.
 * The entry point is public/gateway.php.
 *
 * API clients authenticate with "Authorization: Bearer <token>". Browser code of
 * the existing frontend may rely on the HttpOnly token cookie instead.
 *
 * Cross-site requests: POST bodies must be application/json and no CORS headers
 * are sent, so other sites cannot call the API with a user's cookie.
 *
 * PCI DSS / PII: request bodies, query strings and tokens are never logged.
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

const GATEWAY_MAX_BODY_BYTES = 65536;

/** The request path without the query string. */
function gateway_path(): string
{
    $path = explode('?', (string) ($_SERVER['REQUEST_URI'] ?? '/'), 2)[0];

    return $path === '' ? '/' : $path;
}

function gateway_is_api_path(string $path): bool
{
    return $path === '/api' || str_starts_with($path, '/api/');
}

/**
 * Finds the route for a path and method.
 *
 * @param list<array{methods: list<string>, path: string, handler: string, auth: bool}> $routes
 *
 * @return array{route: array|null, params: array<string, int>, allowed: list<string>}
 *         "route" is null if nothing matches; "allowed" then lists the methods of
 *         the path, and is empty if the path is unknown.
 */
function gateway_match(array $routes, string $method, string $path): array
{
    $method  = $method === 'HEAD' ? 'GET' : $method;
    $allowed = [];

    foreach ($routes as $route) {
        // Parameters are limited to nine digits, so they always fit in an int.
        $pattern = preg_replace('/\\\\\{([a-z_]+)\\\\\}/', '(?<$1>[1-9]\d{0,8})', preg_quote($route['path'], '#'));

        if (preg_match('#^' . $pattern . '$#D', $path, $matches) !== 1) {
            continue;
        }

        if (!in_array($method, $route['methods'], true)) {
            array_push($allowed, ...$route['methods']);
            continue;
        }

        $params = array_map(intval(...), array_filter($matches, is_string(...), ARRAY_FILTER_USE_KEY));

        return ['route' => $route, 'params' => $params, 'allowed' => []];
    }

    return ['route' => null, 'params' => [], 'allowed' => array_values(array_unique($allowed))];
}

/**
 * Handles one API request from start to finish.
 *
 * @param list<array{methods: list<string>, path: string, handler: string, auth: bool}> $routes
 */
function gateway_handle_api(array $routes, string $path): void
{
    $requestId = bin2hex(random_bytes(8));

    header('X-Request-Id: ' . $requestId);
    header('X-Content-Type-Options: nosniff');

    try {
        [$status, $payload] = gateway_dispatch_api($routes, $path);
    } catch (Throwable $e) {
        // The message is logged only for our own configuration and connection errors.
        error_log(sprintf(
            '[GATEWAY] %s %s at %s:%d%s',
            $requestId,
            $e::class,
            basename($e->getFile()),
            $e->getLine(),
            $e::class === RuntimeException::class ? ' ' . $e->getMessage() : ''
        ));

        [$status, $payload] = api_error(500, 'internal_error', 'The request could not be processed.');
    }

    if (isset($payload['error'])) {
        $payload['error']['request_id'] = $requestId;
    }

    gateway_send_json($status, $payload);
}

/**
 * @param list<array{methods: list<string>, path: string, handler: string, auth: bool}> $routes
 *
 * @return array{0: int, 1: array<string, mixed>} HTTP status and payload.
 */
function gateway_dispatch_api(array $routes, string $path): array
{
    $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $match  = gateway_match($routes, $method, $path);

    if ($match['route'] === null) {
        if ($match['allowed'] === []) {
            return api_error(404, 'not_found', 'Unknown API route.');
        }

        header('Allow: ' . implode(', ', $match['allowed']));

        return api_error(405, 'method_not_allowed', 'Method not allowed.');
    }

    if ($match['route']['auth'] && !gateway_authenticate()) {
        header('WWW-Authenticate: Bearer realm="medcare-crm"');

        return api_error(401, 'unauthorized', 'A valid token is required.');
    }

    $body = [];

    if ($method === 'POST') {
        $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0]));

        if ($type !== 'application/json') {
            return api_error(415, 'unsupported_media_type', 'Send the body as application/json.');
        }

        $raw = (string) file_get_contents('php://input', false, null, 0, GATEWAY_MAX_BODY_BYTES + 1);

        if (strlen($raw) > GATEWAY_MAX_BODY_BYTES) {
            return api_error(413, 'payload_too_large', 'The request body is too large.');
        }

        if (trim($raw) !== '') {
            $body = json_decode($raw, true, 16);

            if (!is_array($body)) {
                return api_error(400, 'invalid_json', 'The body must be a JSON object.');
            }
        }
    }

    return $match['route']['handler']([
        'params' => $match['params'],
        'query'  => $_GET,
        'body'   => $body,
    ]);
}

/**
 * Whether the request carries a valid token. An Authorization header takes
 * precedence over the cookie: if it is invalid, the cookie is not used instead.
 */
function gateway_authenticate(): bool
{
    jwt_use_authorization_header();

    return is_logged_in();
}

/** @param array<string, mixed> $payload */
function gateway_send_json(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');

    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}
