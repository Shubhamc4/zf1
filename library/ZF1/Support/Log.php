<?php

declare(strict_types=1);

namespace ZF1\Support;

use Closure;
use JsonSerializable;
use Stringable;
use Throwable;
use Zend_Log;
use Zend_Log_Writer_Stream;
use Zend_Registry;
use ZF1\Foundation\Bootstrap;
use ZF1\Logging\DiscordLogWriter;

/**
 * Modern Logging Facade for Zend Framework 1.
 *
 * @method static void emergency(mixed $message, array $context = [])
 * @method static void alert(mixed $message, array $context = [])
 * @method static void critical(mixed $message, array $context = [])
 * @method static void error(mixed $message, array $context = [])
 * @method static void warning(mixed $message, array $context = [])
 * @method static void notice(mixed $message, array $context = [])
 * @method static void info(mixed $message, array $context = [])
 * @method static void debug(mixed $message, array $context = [])
 * @method static void log(string|int $level, mixed $message, array $context = [])
 * @method static void write(string|int $level, mixed $message, array $context = [])
 */
class Log
{
    /**
     * Standard RFC 5424 / Zend_Log priorities.
     */
    public const EMERGENCY = Zend_Log::EMERG;

    public const ALERT = Zend_Log::ALERT;

    public const CRITICAL = Zend_Log::CRIT;

    public const ERROR = Zend_Log::ERR;

    public const WARNING = Zend_Log::WARN;

    public const NOTICE = Zend_Log::NOTICE;

    public const INFO = Zend_Log::INFO;

    public const DEBUG = Zend_Log::DEBUG;

    /**
     * Human-readable priority names.
     *
     * @var array<int, string>
     */
    protected static array $priorityNames = [
        Zend_Log::EMERG => 'EMERGENCY',
        Zend_Log::ALERT => 'ALERT',
        Zend_Log::CRIT => 'CRITICAL',
        Zend_Log::ERR => 'ERROR',
        Zend_Log::WARN => 'WARNING',
        Zend_Log::NOTICE => 'NOTICE',
        Zend_Log::INFO => 'INFO',
        Zend_Log::DEBUG => 'DEBUG',
    ];

    /**
     * Mapping from level strings to integer priorities.
     *
     * @var array<string, int>
     */
    protected static array $levelMap = [
        'emergency' => Zend_Log::EMERG,
        'emerg' => Zend_Log::EMERG,
        'alert' => Zend_Log::ALERT,
        'critical' => Zend_Log::CRIT,
        'crit' => Zend_Log::CRIT,
        'error' => Zend_Log::ERR,
        'err' => Zend_Log::ERR,
        'warning' => Zend_Log::WARN,
        'warn' => Zend_Log::WARN,
        'notice' => Zend_Log::NOTICE,
        'info' => Zend_Log::INFO,
        'debug' => Zend_Log::DEBUG,
    ];

    /**
     * Shared context appended to all log entries during the request.
     *
     * @var array<string, mixed>
     */
    protected static array $sharedContext = [];

    /**
     * Cached Zend_Log instances by file path.
     *
     * @var array<string, Zend_Log>
     */
    protected static array $loggers = [];

    /**
     * Active channel identifier for this instance.
     */
    protected ?string $channel = null;

    /**
     * Custom target file path for this instance.
     */
    protected ?string $filePath = null;

    /**
     * Custom context bound to this instance.
     *
     * @var array<string, mixed>
     */
    protected array $context = [];

    public function __construct(?string $channel = null, ?string $filePath = null, array $context = [])
    {
        $this->channel = $channel;
        $this->filePath = $filePath;
        $this->context = $context;
    }

    /**
     * Log an emergency message to the logs.
     *
     * @param  array<string, mixed>  $context
     */
    protected function emergency(mixed $message, array $context = []): void
    {
        $this->writeInstance(self::EMERGENCY, $message, $context);
    }

    /**
     * Log an alert message to the logs.
     *
     * @param  array<string, mixed>  $context
     */
    protected function alert(mixed $message, array $context = []): void
    {
        $this->writeInstance(self::ALERT, $message, $context);
    }

    /**
     * Log a critical message to the logs.
     *
     * @param  array<string, mixed>  $context
     */
    protected function critical(mixed $message, array $context = []): void
    {
        $this->writeInstance(self::CRITICAL, $message, $context);
    }

    /**
     * Log an error message to the logs.
     *
     * @param  array<string, mixed>  $context
     */
    protected function error(mixed $message, array $context = []): void
    {
        $this->writeInstance(self::ERROR, $message, $context);
    }

    /**
     * Log a warning message to the logs.
     *
     * @param  array<string, mixed>  $context
     */
    protected function warning(mixed $message, array $context = []): void
    {
        $this->writeInstance(self::WARNING, $message, $context);
    }

    /**
     * Log a notice to the logs.
     *
     * @param  array<string, mixed>  $context
     */
    protected function notice(mixed $message, array $context = []): void
    {
        $this->writeInstance(self::NOTICE, $message, $context);
    }

    /**
     * Log an informational message to the logs.
     *
     * @param  array<string, mixed>  $context
     */
    protected function info(mixed $message, array $context = []): void
    {
        $this->writeInstance(self::INFO, $message, $context);
    }

    /**
     * Log a debug message to the logs.
     *
     * @param  array<string, mixed>  $context
     */
    protected function debug(mixed $message, array $context = []): void
    {
        $this->writeInstance(self::DEBUG, $message, $context);
    }

    /**
     * Log an exception with formatted details and clean stack trace.
     *
     * @param  array<string, mixed>  $context
     */
    protected function exception(Throwable $e, mixed $message = null, array $context = [], int $priority = self::ERROR): void
    {
        $msg = $message !== null ? (string) $message : $e->getMessage();
        $context['exception'] = [
            'class' => get_class($e),
            'message' => $e->getMessage(),
            'code' => $e->getCode(),
            'file' => $e->getFile().':'.$e->getLine(),
            'trace' => function_exists('formatCleanTrace') ? formatCleanTrace($e) : $e->getTraceAsString(),
        ];

        $this->writeInstance($priority, $msg, $context);
    }

    /**
     * Log a message with an arbitrary level.
     *
     * @param  array<string, mixed>  $context
     */
    protected function log(string|int $level, mixed $message, array $context = []): void
    {
        $this->writeInstance($level, $message, $context);
    }

    /**
     * Write a message to the active log.
     *
     * @param  array<string, mixed>  $context
     */
    protected function write(string|int $level, mixed $message, array $context = []): void
    {
        $this->writeInstance($level, $message, $context);
    }

    /**
     * Specify a named channel to write logs to.
     */
    public static function channel(?string $channel = null): static
    {
        return new static($channel);
    }

    /**
     * Log directly to a specific file.
     */
    public static function file(string $path): static
    {
        return new static(null, $path);
    }

    /**
     * Log to a date-stamped rotating daily file (e.g. zf1-YYYY-MM-DD.log).
     */
    public static function daily(?string $name = null): static
    {
        $date = date('Y-m-d');
        $fileName = $name !== null ? "{$name}-{$date}.log" : "zf1-{$date}.log";
        $path = function_exists('storage_path') ? storage_path("logs/{$fileName}") : "logs/{$fileName}";

        return new static('daily', $path);
    }

    /**
     * Share contextual data globally across all subsequent log calls.
     *
     * @param  array<string, mixed>  $context
     */
    public static function shareContext(array $context): void
    {
        self::$sharedContext = array_merge(self::$sharedContext, $context);
    }

    /**
     * Add contextual data for this logger instance or clone.
     *
     * @param  array<string, mixed>  $context
     */
    public function withContext(array $context): static
    {
        $clone = clone $this;
        $clone->context = array_merge($this->context, $context);

        return $clone;
    }

    /**
     * Clear all globally shared context.
     */
    public static function withoutContext(): void
    {
        self::$sharedContext = [];
    }

    /**
     * Get all currently shared context.
     *
     * @return array<string, mixed>
     */
    public static function getSharedContext(): array
    {
        return self::$sharedContext;
    }

    /**
     * Resolve the active maximum log priority threshold.
     */
    public static function resolveMaxPriority(): int
    {
        $level = '';
        if (function_exists('env')) {
            $level = strtolower((string) env('APP_LOG_LEVEL', env('LOG_LEVEL', '')));
        }

        if ($level !== '') {
            return self::normalizeLevel($level);
        }

        $appDebug = function_exists('env') ? (bool) env('APP_DEBUG', false) : false;
        if ($appDebug) {
            return Zend_Log::DEBUG;
        }

        $appEnv = function_exists('env') ? strtolower((string) env('APP_ENV', 'local')) : 'local';

        return match ($appEnv) {
            'production', 'prod' => Zend_Log::INFO,
            default => Zend_Log::DEBUG,
        };
    }

    /**
     * Normalize a level string or integer to a Zend_Log priority.
     */
    public static function normalizeLevel(string|int $level): int
    {
        if (is_int($level)) {
            return $level;
        }

        $key = strtolower(trim($level));

        return self::$levelMap[$key] ?? Zend_Log::INFO;
    }

    /**
     * Write log entry for this instance.
     *
     * @param  array<string, mixed>  $context
     */
    public function writeInstance(string|int $level, mixed $message, array $context = []): void
    {
        $priority = self::normalizeLevel($level);

        $filePath = $this->resolveTargetFile();

        // Only filter by max priority for default general log (when no dedicated file or custom channel was specified)
        if ($filePath === null && $this->channel === null && $priority > self::resolveMaxPriority()) {
            return;
        }

        $mergedContext = array_merge(self::$sharedContext, $this->context, $context);
        $formatted = self::formatPayload($message, $mergedContext);

        $targetFile = $filePath ?? self::getDefaultLogFile();
        self::writeToFile($targetFile, $formatted, $priority);
    }

    /**
     * Format message and context into a log-ready string.
     *
     * @param  array<string, mixed>  $context
     */
    protected static function formatPayload(mixed $message, array $context): string
    {
        if ($message instanceof Throwable) {
            $e = $message;
            $cleanMsg = $e->getMessage();
            $message = get_class($e).': '.$cleanMsg;

            if (! isset($context['exception'])) {
                $context['exception'] = [
                    'file' => $e->getFile().':'.$e->getLine(),
                    'code' => $e->getCode(),
                    'trace' => function_exists('formatCleanTrace') ? formatCleanTrace($e) : $e->getTraceAsString(),
                ];
            }
        }

        if (isset($context['exception']) && $context['exception'] instanceof Throwable) {
            $e = $context['exception'];
            $context['exception'] = [
                'class' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
                'code' => $e->getCode(),
                'trace' => function_exists('formatCleanTrace') ? formatCleanTrace($e) : $e->getTraceAsString(),
            ];
        }

        if ($message instanceof Closure) {
            $message = $message();
        }

        if (is_array($message) || ($message instanceof JsonSerializable)) {
            $message = json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } elseif ($message instanceof Stringable || (is_object($message) && method_exists($message, '__toString'))) {
            $message = (string) $message;
        } elseif (is_bool($message)) {
            $message = $message ? 'true' : 'false';
        } elseif ($message === null) {
            $message = 'null';
        } elseif (! is_scalar($message)) {
            $message = json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } else {
            $message = (string) $message;
        }

        $message = self::interpolate($message, $context);

        if (! empty($context)) {
            $jsonContext = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($jsonContext !== false) {
                $message .= ' '.$jsonContext;
            }
        }

        return $message;
    }

    /**
     * Interpolate context values into message placeholders.
     *
     * @param  array<string, mixed>  $context
     */
    protected static function interpolate(string $message, array &$context): string
    {
        if (! str_contains($message, '{') || empty($context)) {
            return $message;
        }

        $replace = [];
        foreach ($context as $key => $val) {
            $placeholder = '{'.$key.'}';
            if (str_contains($message, $placeholder)) {
                if (is_scalar($val) || (is_object($val) && method_exists($val, '__toString'))) {
                    $replace[$placeholder] = (string) $val;
                    unset($context[$key]);
                } elseif ($val === null) {
                    $replace[$placeholder] = 'null';
                    unset($context[$key]);
                } elseif (is_array($val) || is_object($val)) {
                    $replace[$placeholder] = json_encode($val, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    unset($context[$key]);
                }
            }
        }

        return strtr($message, $replace);
    }

    /**
     * Write formatted log to a specific file using Zend_Log stream writer.
     */
    protected static function writeToFile(string $filePath, string $message, int $priority): void
    {
        $dir = dirname($filePath);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        if (! file_exists($filePath)) {
            @touch($filePath);
            @chmod($filePath, 0664);
        }

        if ($filePath === self::getDefaultLogFile() && Zend_Registry::isRegistered('logger')) {
            try {
                $regLogger = Zend_Registry::get('logger');
                if ($regLogger instanceof Zend_Log) {
                    $regLogger->log($message, $priority);

                    return;
                }
            } catch (Throwable) {
                // Ignore registry access error and fallback to direct write
            }
        }

        try {
            if (! isset(self::$loggers[$filePath])) {
                $writer = new Zend_Log_Writer_Stream($filePath, 'a');
                $logger = new Zend_Log($writer);
                if ($filePath === self::getDefaultLogFile() && class_exists(DiscordLogWriter::class)) {
                    $logger->addWriter(new DiscordLogWriter);
                }
                self::$loggers[$filePath] = $logger;
            }

            self::$loggers[$filePath]->log($message, $priority);
        } catch (Throwable) {
            $priorityName = self::$priorityNames[$priority] ?? 'INFO';
            $line = sprintf("%s %s (%d): %s\n", date('c'), $priorityName, $priority, $message);
            @file_put_contents($filePath, $line, FILE_APPEND | LOCK_EX);
        }
    }

    /**
     * Resolve target file for current instance or channel.
     */
    protected function resolveTargetFile(): ?string
    {
        if ($this->filePath !== null) {
            return $this->filePath;
        }

        if ($this->channel === null || $this->channel === 'single' || $this->channel === 'default') {
            return null;
        }

        if ($this->channel === 'daily') {
            $date = date('Y-m-d');

            return function_exists('storage_path') ? storage_path("logs/zf1-{$date}.log") : "logs/zf1-{$date}.log";
        }

        if ($this->channel === 'debug') {
            return function_exists('storage_path') ? storage_path('logs/debug.log') : 'logs/debug.log';
        }

        if ($this->channel === 'queue' || $this->channel === 'worker') {
            return function_exists('storage_path') ? storage_path('logs/queue.log') : 'logs/queue.log';
        }

        $cleanName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $this->channel);

        return function_exists('storage_path') ? storage_path("logs/{$cleanName}.log") : "logs/{$cleanName}.log";
    }

    /**
     * Get default log file path.
     */
    public static function getDefaultLogFile(): string
    {
        if (class_exists(Bootstrap::class) && method_exists(Bootstrap::class, 'getDefaultLogFile')) {
            return Bootstrap::getDefaultLogFile();
        }

        return function_exists('storage_path') ? storage_path('logs/zf1.log') : 'logs/zf1.log';
    }

    /**
     * Clear / truncate a log file.
     */
    public static function clear(?string $channel = null): bool
    {
        $file = (new static($channel))->resolveTargetFile() ?? self::getDefaultLogFile();
        if (file_exists($file)) {
            unset(self::$loggers[$file]);

            return @file_put_contents($file, '') !== false;
        }

        return true;
    }

    /**
     * Forward dynamic instance calls to writeInstance.
     *
     * @param  array<mixed>  $arguments
     */
    public function __call(string $method, array $arguments): void
    {
        if ($method === 'exception') {
            $this->exception(...$arguments);

            return;
        }

        $message = $arguments[0] ?? '';
        $context = $arguments[1] ?? [];

        if ($method === 'log' || $method === 'write') {
            $level = $arguments[0] ?? 'info';
            $message = $arguments[1] ?? '';
            $context = $arguments[2] ?? [];
            $this->writeInstance($level, $message, $context);

            return;
        }

        $this->writeInstance($method, $message, $context);
    }

    /**
     * Forward dynamic static calls into the default logger instance.
     *
     * @param  array<mixed>  $arguments
     */
    public static function __callStatic(string $method, array $arguments): mixed
    {
        return (new static)->{$method}(...$arguments);
    }

    /**
     * Reset cached writers and shared context (useful for testing).
     */
    public static function reset(): void
    {
        self::$sharedContext = [];
        self::$loggers = [];
    }
}
