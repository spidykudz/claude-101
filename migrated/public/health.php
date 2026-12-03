<?php
/**
 * Liveness endpoint (PHP 8.3+), used by the container health check.
 *
 * Answers 200 whenever Apache and PHP can serve requests. It connects to no
 * dependency, so an outage elsewhere does not mark this container unhealthy.
 * Circuit states are shown to requests from inside the container only.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/CircuitBreaker.php';

$response = ['status' => 'ok'];

if (in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    foreach (['database', 'redis', 'rabbitmq'] as $service) {
        $response['circuits'][$service] = CircuitBreaker::forService($service)->state();
    }
}

header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode($response);
