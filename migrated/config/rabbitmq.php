<?php
/**
 * RabbitMQ queue (PHP 8.3+, php-amqplib).
 *
 * Topology (all durable):
 *     medcare.events      topic exchange  -> queue medcare.audit
 *     medcare.events.dlx  fanout exchange -> queue medcare.audit.dead
 *
 * Messages that the worker rejects end up in medcare.audit.dead.
 * The consumer is workers/queue_worker.php.
 *
 * PCI DSS / PII: payloads carry identifiers, amounts and status codes only. Never
 * publish card data, national_id, names, contact details or submitted free text.
 *
 * Environment: RABBITMQ_HOST, RABBITMQ_PORT (5672), RABBITMQ_USER,
 *              RABBITMQ_PASS, RABBITMQ_VHOST ("/").
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/CircuitBreaker.php';

// The Docker image keeps dependencies outside the mounted source folder.
(static function (): void {
    $autoload = (getenv('MEDCARE_VENDOR_DIR') ?: __DIR__ . '/../vendor') . '/autoload.php';

    if (is_file($autoload)) {
        require_once $autoload;
    }
})();

const QUEUE_EXCHANGE             = 'medcare.events';
const QUEUE_AUDIT                = 'medcare.audit';
const QUEUE_DEAD_LETTER_EXCHANGE = 'medcare.events.dlx';
const QUEUE_DEAD_LETTER          = 'medcare.audit.dead';

const EVENT_PATIENT_CREATED  = 'patient.created';
const EVENT_PAYMENT_RECORDED = 'payment.recorded';

/**
 * Opens a new broker connection. The caller must close it.
 *
 * @param int $heartbeat Seconds; 0 disables. Use it for long-running consumers only.
 *
 * @throws RuntimeException if RabbitMQ is not configured or the client library is missing.
 * @throws Exception        if the broker cannot be reached or rejects the login.
 */
function rabbitmq_connect(int $heartbeat = 0): PhpAmqpLib\Connection\AMQPStreamConnection
{
    $host     = (string) getenv('RABBITMQ_HOST');
    $user     = (string) getenv('RABBITMQ_USER');
    $password = (string) getenv('RABBITMQ_PASS');

    if ($host === '' || $user === '' || $password === '') {
        throw new RuntimeException('RabbitMQ is not configured.');
    }

    if (!class_exists(PhpAmqpLib\Connection\AMQPStreamConnection::class)) {
        throw new RuntimeException('php-amqplib is not installed.');
    }

    return new PhpAmqpLib\Connection\AMQPStreamConnection(
        $host,
        (int) (getenv('RABBITMQ_PORT') ?: 5672),
        $user,
        $password,
        (string) (getenv('RABBITMQ_VHOST') ?: '/'),
        connection_timeout: 2.0,
        // Must be at least twice the heartbeat.
        read_write_timeout: $heartbeat > 0 ? $heartbeat * 3.0 : 3.0,
        keepalive: $heartbeat > 0,
        heartbeat: $heartbeat,
    );
}

/**
 * Declares the exchanges, queues and bindings. Safe to call repeatedly.
 * Publisher and worker both call it, so no message is dropped if the worker has never run.
 */
function rabbitmq_declare_topology(PhpAmqpLib\Channel\AMQPChannel $channel): void
{
    // exchange_declare(name, type, passive, durable, auto_delete)
    $channel->exchange_declare(QUEUE_DEAD_LETTER_EXCHANGE, 'fanout', false, true, false);
    // queue_declare(name, passive, durable, exclusive, auto_delete, nowait, arguments)
    $channel->queue_declare(QUEUE_DEAD_LETTER, false, true, false, false);
    $channel->queue_bind(QUEUE_DEAD_LETTER, QUEUE_DEAD_LETTER_EXCHANGE);

    $channel->exchange_declare(QUEUE_EXCHANGE, 'topic', false, true, false);
    $channel->queue_declare(
        QUEUE_AUDIT,
        false,
        true,
        false,
        false,
        false,
        new PhpAmqpLib\Wire\AMQPTable(['x-dead-letter-exchange' => QUEUE_DEAD_LETTER_EXCHANGE])
    );

    foreach ([EVENT_PATIENT_CREATED, EVENT_PAYMENT_RECORDED] as $event) {
        $channel->queue_bind(QUEUE_AUDIT, QUEUE_EXCHANGE, $event);
    }
}

/**
 * Publishes a persistent event and waits for the broker to confirm it.
 *
 * Never throws: call it after the database write is committed, so that a broker
 * outage cannot fail a request whose data is already saved.
 *
 * After repeated failures the "rabbitmq" circuit breaker rejects events at once.
 * A failed publish is not retried, because the broker may already hold the message.
 *
 * @param array<string, int|float|string|null> $payload Identifiers, amounts and status codes only.
 *
 * @return bool True only if the broker confirmed the message.
 */
function queue_publish(string $event, array $payload): bool
{
    $connection = null;
    $published  = false;
    $breaker    = CircuitBreaker::forService('rabbitmq');

    if (!$breaker->allowRequest()) {
        error_log(sprintf('[QUEUE ERROR] publish %s skipped: circuit open', $event));

        return false;
    }

    try {
        $connection = rabbitmq_connect();
        $channel    = $connection->channel();
        rabbitmq_declare_topology($channel);

        $rejected = false;
        $channel->set_nack_handler(static function () use (&$rejected): void {
            $rejected = true;
        });
        $channel->confirm_select();

        $eventId = bin2hex(random_bytes(16));
        $message = new PhpAmqpLib\Message\AMQPMessage(
            json_encode(
                ['id' => $eventId, 'event' => $event, 'occurred_at' => date(DATE_ATOM), 'payload' => $payload],
                JSON_THROW_ON_ERROR
            ),
            [
                'content_type'  => 'application/json',
                'delivery_mode' => PhpAmqpLib\Message\AMQPMessage::DELIVERY_MODE_PERSISTENT,
                'message_id'    => $eventId,
            ]
        );

        $channel->basic_publish($message, QUEUE_EXCHANGE, $event);
        $channel->wait_for_pending_acks(3.0);

        $published = !$rejected;
        $channel->close();
    } catch (Throwable $e) {
        rabbitmq_log_failure('publish ' . $event, $e);
    } finally {
        try {
            $connection?->close();
        } catch (Throwable $e) {
            rabbitmq_log_failure('close', $e);
        }
    }

    if ($published) {
        $breaker->recordSuccess();
    } else {
        $breaker->recordFailure();
    }

    return $published;
}

/** Only the operation and exception class are logged: messages can contain connection details. */
function rabbitmq_log_failure(string $operation, Throwable $e): void
{
    error_log(sprintf('[QUEUE ERROR] %s failed (%s)', $operation, $e::class));
}
