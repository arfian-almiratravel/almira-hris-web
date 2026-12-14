<?php

namespace Tests\Feature\Audit;

use App\Services\Audit\Logging\RedactingTap;
use App\Services\Audit\Logging\RedactionProcessor;
use App\Services\Audit\Redactor;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Monolog\Handler\TestHandler;
use Monolog\Logger;

class LoggingRedactionTest extends AuditTestCase
{
    public function test_monolog_processor_redacts_message_and_context(): void
    {
        $handler = new TestHandler;
        $logger = new Logger('t10', [$handler]);
        $logger->pushProcessor(new RedactionProcessor(app(Redactor::class)));

        $logger->info('login failed password=hunter2 for user@example.invalid', [
            'nik' => '3200000000000001',
            'npwp' => '09.999.999.9-999.000',
            'phone' => '081234567890',
            'address' => 'Jl Rahasia 1',
            'salary' => '15000000',
            'token' => 'abc123',
            'cookie' => 'session=xyz',
            'status' => 'denied',
        ]);

        $logger->info('query', [
            'sql' => 'update users set password = ? where nik = ?',
            'bindings' => ['hunter2', '3200000000000001'],
        ]);

        $record = $handler->getRecords()[0];
        $encoded = json_encode([$record->message, $record->context]) ?: '';
        $queryRecord = $handler->getRecords()[1];
        $encodedQuery = json_encode([$queryRecord->message, $queryRecord->context]) ?: '';

        foreach (['hunter2', 'user@example.invalid', '3200000000000001', '09.999.999.9-999.000', '081234567890', 'Jl Rahasia 1', '15000000', 'abc123', 'session=xyz'] as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
            $this->assertStringNotContainsString($secret, $encodedQuery);
        }

        $this->assertSame('denied', $record->context['status']);
        $this->assertStringContainsString('[redacted]', (string) json_encode($record->context));
        $this->assertStringContainsString('password=[redacted]', (string) $queryRecord->context['sql']);
    }

    public function test_configured_channel_tap_redacts_log_file_output(): void
    {
        $path = storage_path('framework/testing/logs/t10-'.Str::ulid().'.log');
        File::ensureDirectoryExists(dirname($path));

        config([
            'logging.channels.t10_redaction' => [
                'driver' => 'single',
                'path' => $path,
                'level' => 'debug',
                'replace_placeholders' => true,
                'tap' => [RedactingTap::class],
            ],
        ]);

        Log::forgetChannel('t10_redaction');

        Log::channel('t10_redaction')->info('query user@example.invalid password=hunter2', [
            'nik' => '3200000000000001',
            'token' => 'abc123',
            'status' => 'ok',
        ]);

        $contents = (string) file_get_contents($path);

        foreach (['hunter2', 'user@example.invalid', '3200000000000001', 'abc123'] as $secret) {
            $this->assertStringNotContainsString($secret, $contents);
        }

        $this->assertStringContainsString('[redacted]', $contents);
        $this->assertStringContainsString('status', $contents);

        @unlink($path);
    }

    public function test_default_channels_are_wired_with_the_redaction_tap(): void
    {
        $this->assertContains(RedactingTap::class, config('logging.channels.single.tap'));
        $this->assertContains(RedactingTap::class, config('logging.channels.daily.tap'));
        $this->assertContains(RedactingTap::class, config('logging.channels.stack.tap'));
    }
}
