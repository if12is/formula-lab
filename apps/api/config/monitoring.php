<?php

use App\Exceptions\Domain\BusinessRuleViolationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
| V-04 / V-05: monitoring (health, structured logs, error reporting) and deployment safety. See orchestration/context/monitoring-runbook.md.
| Every number here is an operating choice of the owner, not a regulatory or chemical value (HUMAN-TODO V-04).
*/
return [
    'health' => [
        /* The checks whose failure makes /health/ready answer 503. The others only turn the overall status into a warning. */
        'critical' => ['database', 'queue', 'storage'],

        /* Hours since the newest successful backup before the check warns. The scheduler takes one a day (config/backup.php). */
        'backup_max_age_hours' => (int) env('MONITORING_BACKUP_MAX_AGE_HOURS', 36),

        /* Minutes since the newest Sanad pull before the check warns. The scheduler pulls hourly (routes/console.php). */
        'sanad_sync_max_age_minutes' => (int) env('MONITORING_SANAD_SYNC_MAX_AGE_MINUTES', 180),

        /* Free disk space (MB) on the storage disk below which the check warns; null disables the free-space part. */
        'storage_min_free_mb' => env('MONITORING_STORAGE_MIN_FREE_MB') !== null ? (int) env('MONITORING_STORAGE_MIN_FREE_MB') : null,
    ],

    'self_check' => [
        /* The scheduled command `monitoring:self-check` runs every this many minutes (1, 2, 5, 10, 15, 20, 30). */
        'every_minutes' => (int) env('MONITORING_SELF_CHECK_EVERY_MINUTES', 5),

        /* Cache key holding the newest result (a result is also written to the log). */
        'cache_key' => 'monitoring.last_self_check',
    ],

    'logging' => [
        /* Header carrying a caller-supplied request id; a value that is not 8-64 letters, digits, dots, dashes or underscores is replaced. */
        'request_id_header' => 'X-Request-Id',

        /* One `request.completed` line per request (method, route name, status, duration), never the query string or body. */
        'log_requests' => (bool) env('MONITORING_LOG_REQUESTS', true),

        /* Routes left out of the request log (probes would drown it). */
        'quiet_routes' => ['health.live', 'health.ready'],

        /*
        | Any context or extra key containing one of these words is replaced by [redacted] before a line is written, at any depth: formula
        | composition, costs and prices must never reach a log, and neither must credentials.
        */
        'sensitive_key_words' => [
            'composition', 'percentage', 'pct', 'cost', 'price', 'amount', 'quantity', 'qty', 'margin', 'formula_lines', 'lines', 'ingredients',
            'password', 'passwd', 'secret', 'token', 'authorization', 'cookie', 'api_key', 'api-key', 'apikey', 'master_key', 'encryption_key', 'private_key', 'session', 'dsn', 'bearer',
        ],

        /* Exception messages can carry values (a failed cost calculation); by default only class, code and file:line are logged. */
        'include_exception_messages' => (bool) env('MONITORING_LOG_EXCEPTION_MESSAGES', false),
    ],

    /*
    | Error reporting hook. OFF by default and not tied to any vendor: `driver` picks how a reported exception leaves the app.
    |   null    : nothing (the exception is still written to the normal log)
    |   log     : one structured line on the `monitoring.error_reporting.log_channel` channel
    |   webhook : one JSON POST to `webhook.url` (any HTTP endpoint that accepts JSON; a vendor adapter is a separate, later decision)
    | The payload holds the exception class, file:line, request id, route name and environment; the message only when include_message is true.
    */
    'error_reporting' => [
        'enabled' => (bool) env('ERROR_REPORTING_ENABLED', false),
        'driver' => env('ERROR_REPORTING_DRIVER', 'null'),
        'include_message' => (bool) env('ERROR_REPORTING_INCLUDE_MESSAGE', false),

        /* The same exception (class + file:line) is reported at most once per this many seconds. */
        'throttle_seconds' => (int) env('ERROR_REPORTING_THROTTLE_SECONDS', 60),

        /* Exceptions that are an answer to the caller, not a fault of the server. */
        'ignore' => [
            AuthenticationException::class,
            AuthorizationException::class,
            ModelNotFoundException::class,
            ValidationException::class,
            HttpException::class,
            BusinessRuleViolationException::class,
        ],

        'log_channel' => env('ERROR_REPORTING_LOG_CHANNEL', 'stderr_json'),

        'webhook' => [
            'url' => env('ERROR_REPORTING_WEBHOOK_URL'),
            /* Sent as `Authorization: Bearer <token>` when set. */
            'token' => env('ERROR_REPORTING_WEBHOOK_TOKEN'),
            'timeout_seconds' => (int) env('ERROR_REPORTING_WEBHOOK_TIMEOUT', 3),
        ],
    ],

    'deploy' => [
        /* `deploy:preflight --require-backup`: the newest successful backup must be at most this many hours old. */
        'backup_max_age_hours' => (int) env('DEPLOY_BACKUP_MAX_AGE_HOURS', 1),

        /*
        | A pending migration that contains one of these operations needs the marker comment below (with a reason) or the deploy is refused.
        | Patterns are case-insensitive regular expressions matched against the migration source.
        */
        'destructive_patterns' => [
            'drop_column' => '->dropColumn\s*\(|->dropColumns\s*\(|Schema::dropColumns\s*\(',
            'drop_table' => 'Schema::drop(?:IfExists)?\s*\(|->drop\s*\(\s*\)',
            'drop_index_or_constraint' => '->drop(?:Primary|Unique|Index|Foreign|SpatialIndex|FullText|Constrained|ConstrainedForeignId)\w*\s*\(',
            'rename' => '->renameColumn\s*\(|Schema::rename\s*\(|->renameIndex\s*\(',
            'change_column' => '->change\s*\(\s*\)',
            'raw_destructive_sql' => '\b(?:DROP\s+(?:TABLE|COLUMN|SCHEMA|DATABASE|INDEX|CONSTRAINT|TRIGGER)|TRUNCATE|DELETE\s+FROM|ALTER\s+TABLE\s+\S+\s+(?:DROP|RENAME))\b',
        ],

        /* The marker a migration carries when its destructive step was reviewed: `// deploy:destructive-approved <reason>`. */
        'marker' => 'deploy:destructive-approved',
    ],
];
