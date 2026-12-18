<?php

use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\SyslogHandler;
use Monolog\Handler\SyslogUdpHandler;
use Monolog\Processor\PsrLogMessageProcessor;

// AUTH-ONLY syslog security forwarding (study §6.2): the `security` channel
// talks to the host-local syslog socket only (facility local0, program
// hse-cod); rsyslog on the host forwards it to the Graylog collector — the
// application never dials the collector itself. Disabled by default: while
// HSE_SECURITY_SYSLOG_ENABLED is not true the channel is a null handler and
// the forwarder's enabled-check emits nothing. The extra `enabled`,
// `facility` and `level` keys document the defaults in both branches (the
// null driver ignores them); the forwarder reads `enabled` at runtime.
$securitySyslogEnabled = filter_var(env('HSE_SECURITY_SYSLOG_ENABLED', false), FILTER_VALIDATE_BOOLEAN);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Log Channel
    |--------------------------------------------------------------------------
    |
    | This option defines the default log channel that is utilized to write
    | messages to your logs. The value provided here should match one of
    | the channels present in the list of "channels" configured below.
    |
    */

    'default' => env('LOG_CHANNEL', 'stack'),

    /*
    |--------------------------------------------------------------------------
    | Deprecations Log Channel
    |--------------------------------------------------------------------------
    |
    | This option controls the log channel that should be used to log warnings
    | regarding deprecated PHP and library features. This allows you to get
    | your application ready for upcoming major versions of dependencies.
    |
    */

    'deprecations' => [
        'channel' => env('LOG_DEPRECATIONS_CHANNEL', 'null'),
        'trace' => env('LOG_DEPRECATIONS_TRACE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Log Channels
    |--------------------------------------------------------------------------
    |
    | Here you may configure the log channels for your application. Laravel
    | utilizes the Monolog PHP logging library, which includes a variety
    | of powerful log handlers and formatters that you're free to use.
    |
    | Available drivers: "single", "daily", "slack", "syslog",
    |                    "errorlog", "monolog", "custom", "stack"
    |
    */

    'channels' => [

        'stack' => [
            'driver' => 'stack',
            'channels' => explode(',', env('LOG_STACK', 'single')),
            'ignore_exceptions' => false,
        ],

        'single' => [
            'driver' => 'single',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
        ],

        'daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => env('LOG_DAILY_DAYS', 14),
            'replace_placeholders' => true,
        ],

        'slack' => [
            'driver' => 'slack',
            'url' => env('LOG_SLACK_WEBHOOK_URL'),
            'username' => env('LOG_SLACK_USERNAME', 'Laravel Log'),
            'emoji' => env('LOG_SLACK_EMOJI', ':boom:'),
            'level' => env('LOG_LEVEL', 'critical'),
            'replace_placeholders' => true,
        ],

        'papertrail' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => env('LOG_PAPERTRAIL_HANDLER', SyslogUdpHandler::class),
            'handler_with' => [
                'host' => env('PAPERTRAIL_URL'),
                'port' => env('PAPERTRAIL_PORT'),
                'connectionString' => 'tls://'.env('PAPERTRAIL_URL').':'.env('PAPERTRAIL_PORT'),
            ],
            'processors' => [PsrLogMessageProcessor::class],
        ],

        'stderr' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => StreamHandler::class,
            'formatter' => env('LOG_STDERR_FORMATTER'),
            'with' => [
                'stream' => 'php://stderr',
            ],
            'processors' => [PsrLogMessageProcessor::class],
        ],

        'syslog' => [
            'driver' => 'syslog',
            'level' => env('LOG_LEVEL', 'debug'),
            'facility' => env('LOG_SYSLOG_FACILITY', LOG_USER),
            'replace_placeholders' => true,
        ],

        // NOTE: the `monolog` driver (not `syslog`) is required here: Laravel's
        // syslog driver hardcodes the SyslogHandler ident from app.name
        // (Str::snake(app.name, '-')), giving programname
        // `g-t-f-t-h-s-e--c-o-d`, which the rsyslog filter
        // `$programname == 'hse-cod'` can never match (D1). Passing the
        // handler explicitly pins ident `hse-cod` end-to-end (openlog tag).
        'security' => $securitySyslogEnabled ? [
            'driver' => 'monolog',
            'handler' => SyslogHandler::class,
            'handler_with' => [
                'ident' => 'hse-cod',
                'facility' => env('HSE_SECURITY_SYSLOG_FACILITY', 'local0'),
            ],
            'level' => env('HSE_SECURITY_SYSLOG_LEVEL', 'info'),
            'facility' => env('HSE_SECURITY_SYSLOG_FACILITY', 'local0'),
            'processors' => [PsrLogMessageProcessor::class],
            'enabled' => true,
        ] : [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
            'level' => env('HSE_SECURITY_SYSLOG_LEVEL', 'info'),
            'facility' => env('HSE_SECURITY_SYSLOG_FACILITY', 'local0'),
            'enabled' => false,
        ],

        'errorlog' => [
            'driver' => 'errorlog',
            'level' => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
        ],

        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        'emergency' => [
            'path' => storage_path('logs/laravel.log'),
        ],

    ],

];
