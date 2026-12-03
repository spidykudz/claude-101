<?php
/**
 * Queue worker (PHP 8.3+): consumes medcare.audit and writes one audit_logs row per event.
 *
 * Runs in the php83-worker container. Manual run (inside migrated/):
 *     php workers/queue_worker.php
 *
 * Failure handling:
 *     - malformed message, or data the database rejects: dead-lettered
 *     - any other failure (database unavailable): requeued, and the worker exits
 *       so that it restarts with a fresh database connection
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/rabbitmq.php';

/**
 * Turns a message body into an audit_logs record.
 *
 * @return array{tenant_id: int, user_id: int|null, action: string, entity_type: string, entity_id: int, details: string}|null
 *         Null if the message is malformed.
 */
function audit_record_from_message(string $body): ?array
{
    $message = json_decode($body, true);

    if (!is_array($message) || !is_string($message['id'] ?? null) || !is_array($message['payload'] ?? null)) {
        return null;
    }

    $payload = $message['payload'];
    $event   = $message['event'] ?? null;

    [$entityType, $entityKey, $detailKeys] = match ($event) {
        EVENT_PATIENT_CREATED  => ['patient', 'patient_id', []],
        EVENT_PAYMENT_RECORDED => ['invoice', 'invoice_id', ['amount', 'reference_no', 'status']],
        default                => [null, null, []],
    };

    if ($entityType === null || !is_int($payload['tenant_id'] ?? null) || !is_int($payload[$entityKey] ?? null)) {
        return null;
    }

    // Only listed keys are stored, so unexpected data never reaches the audit log.
    $details = ['event_id' => $message['id']] + array_intersect_key($payload, array_flip($detailKeys));

    return [
        'tenant_id'   => $payload['tenant_id'],
        'user_id'     => is_int($payload['user_id'] ?? null) ? $payload['user_id'] : null,
        'action'      => $event,
        'entity_type' => $entityType,
        'entity_id'   => $payload[$entityKey],
        'details'     => (string) json_encode($details),
    ];
}

/**
 * Inserts the record unless it already exists, because RabbitMQ can deliver a message twice.
 * This check is sufficient for a single worker only.
 *
 * @param array{tenant_id: int, user_id: int|null, action: string, entity_type: string, entity_id: int, details: string} $record
 *
 * @throws PDOException|RuntimeException
 */
function store_audit_record(array $record): void
{
    db_transaction(static function () use ($record): void {
        $existing = db_fetch_one(db_query(
            'SELECT id FROM audit_logs WHERE tenant_id = ? AND action = ? AND entity_id = ? AND details = ? LIMIT 1',
            [$record['tenant_id'], $record['action'], $record['entity_id'], $record['details']]
        ));

        if ($existing !== null) {
            return;
        }

        db_query(
            'INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, details) '
            . 'VALUES (?, ?, ?, ?, ?, ?)',
            [
                $record['tenant_id'],
                $record['user_id'],
                $record['action'],
                $record['entity_type'],
                $record['entity_id'],
                $record['details'],
            ]
        );
    });
}

$running = true;

if (extension_loaded('pcntl')) {
    pcntl_async_signals(true);

    $stop = static function () use (&$running): void {
        $running = false;
    };

    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}

try {
    $connection = rabbitmq_connect(heartbeat: 30);
    $channel    = $connection->channel();
    rabbitmq_declare_topology($channel);
    $channel->basic_qos(0, 1, false);

    $failed = false;

    $handle = static function (PhpAmqpLib\Message\AMQPMessage $message) use (&$running, &$failed): void {
        $record = audit_record_from_message($message->getBody());

        if ($record === null) {
            error_log('[WORKER] Malformed message dead-lettered.');
            $message->nack(false);

            return;
        }

        try {
            store_audit_record($record);
        } catch (Throwable $e) {
            // SQLSTATE classes 22 (data) and 23 (integrity) fail again on every retry.
            $permanent = $e instanceof PDOException && in_array(substr((string) $e->getCode(), 0, 2), ['22', '23'], true);

            error_log(sprintf('[WORKER] Could not store audit record (%s).', $e::class));
            $message->nack(!$permanent);

            if (!$permanent) {
                $failed  = true;
                $running = false;
            }

            return;
        }

        $message->ack();
    };

    // basic_consume(queue, consumer_tag, no_local, no_ack, exclusive, nowait, callback)
    $channel->basic_consume(QUEUE_AUDIT, '', false, false, false, false, $handle);

    fwrite(STDOUT, "[worker] Waiting for events.\n");

    while ($running && $channel->is_consuming()) {
        try {
            $channel->wait(null, false, 5);
        } catch (PhpAmqpLib\Exception\AMQPTimeoutException) {
            // No message within the wait window; check $running again.
        }
    }

    $channel->close();
    $connection->close();
} catch (Throwable $e) {
    rabbitmq_log_failure('worker', $e);
    sleep(5);
    exit(1);
}

if ($failed) {
    // Delays the container restart, so that an outage does not cause a busy retry loop.
    sleep(5);
    exit(1);
}

exit(0);
