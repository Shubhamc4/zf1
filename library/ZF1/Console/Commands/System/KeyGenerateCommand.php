<?php

declare(strict_types=1);

namespace ZF1\Console\Commands\System;

use Throwable;
use ZF1\Console\Command;
use ZF1\Encryption\Crypt;

final class KeyGenerateCommand extends Command
{
    protected string $signature = 'key:generate {--show : Display the key instead of modifying files} {--force : Force overwriting an existing APP_KEY}';

    protected string $description = 'Set the application key';

    public function handle(): int
    {
        try {
            $key = Crypt::generateKey();

            if ((bool) $this->option('show')) {
                $this->comment($key);

                return 0;
            }

            $envPath = base_path('.env');
            if (! file_exists($envPath)) {
                $this->error('.env file not found. Copy .env.example to .env first.');

                return 1;
            }

            $contents = file_get_contents($envPath);
            if ($contents === false) {
                $this->error('Unable to read .env file.');

                return 1;
            }

            $hasAppKey = preg_match('/^APP_KEY=(.*)$/m', $contents, $matches) === 1;
            $existingKey = $hasAppKey ? trim((string) $matches[1]) : '';

            if ($existingKey !== '' && ! (bool) $this->option('force')) {
                $this->error('APP_KEY is already set in .env. Use --force to overwrite.');

                return 1;
            }

            $newline = str_contains($contents, "\r\n") ? "\r\n" : "\n";

            if ($hasAppKey) {
                $updated = preg_replace('/^APP_KEY=.*$/m', "APP_KEY={$key}", $contents, 1);
            } elseif (preg_match('/^APP_ENV\s*=.*$/m', $contents)) {
                $updated = preg_replace_callback(
                    '/^APP_ENV\s*=.*$/m',
                    static fn (array $match): string => $match[0].$newline."APP_KEY={$key}",
                    $contents,
                    1
                );
            } else {
                $separator = str_ends_with($contents, "\n") || str_ends_with($contents, "\r") ? '' : $newline;
                $updated = $contents.$separator."APP_KEY={$key}".$newline;
            }

            if ($updated === null || file_put_contents($envPath, $updated) === false) {
                $this->error('Failed to write APP_KEY to .env.');

                return 1;
            }

            $this->info('Application key set successfully.');

            return 0;
        } catch (Throwable $e) {
            $this->error('Error: '.$e->getMessage());

            return 1;
        }
    }
}
