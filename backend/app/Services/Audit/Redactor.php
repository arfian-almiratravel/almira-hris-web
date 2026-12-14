<?php

namespace App\Services\Audit;

use Illuminate\Support\Str;

/**
 * Central redaction rules for audit rows, logs, outbox payloads, and job
 * error messages (AC-P18-5, AC-X13).
 *
 * Two separate concerns:
 *  - `changedFields()` keeps only safe *field names* for audit metadata.
 *  - `redact()`/`redactString()` scrub sensitive *values* before anything is
 *    logged or stored in an outbox payload / error column.
 *
 * The list is deliberately broad; adding a sensitive key here is always safe.
 */
final class Redactor
{
    /**
     * Field/value names that must never leave the server or appear in audit/log.
     *
     * @var list<string>
     */
    public const SENSITIVE = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'access_token',
        'refresh_token',
        'remember_token',
        'api_token',
        'secret',
        'client_secret',
        'authorization',
        'cookie',
        'set-cookie',
        'body',
        'raw_body',
        'request_body',
        'bindings',
        'file',
        'file_content',
        'content',
        'nik',
        'nik_encrypted',
        'npwp',
        'npwp_encrypted',
        'salary',
        'compensation',
        'medical',
        'medical_note',
        'emergency_contact',
        'birth_date',
        'birth_place',
        'address',
        'phone',
        'email',
        'personal_email',
        'bank_account',
        'iban',
    ];

    /**
     * Reduce arbitrary audit input to an ordered list of safe field names.
     *
     * Accepts either a list of names (`['status', 'name']`) or a map whose
     * values are ignored (`['status' => 'active', 'password' => '...']`).
     *
     * @param  array<array-key, mixed>  $fields
     * @return list<string>
     */
    public function changedFields(array $fields): array
    {
        $names = [];

        foreach ($fields as $key => $value) {
            $name = is_string($key) ? $key : (is_string($value) ? $value : null);

            if ($name === null) {
                continue;
            }

            $name = $this->normalizeName($name);

            if ($name === '' || $this->isSensitive($name)) {
                continue;
            }

            $names[] = $name;
        }

        return array_values(array_unique($names));
    }

    public function isSensitive(string $key): bool
    {
        $normalized = strtolower($this->normalizeName($key));

        foreach (self::SENSITIVE as $sensitive) {
            if ($normalized === $sensitive || str_ends_with($normalized, '_'.$sensitive)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Recursively replace sensitive values with a fixed marker.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redact(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitive($key)) {
                $clean[$key] = '[redacted]';

                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->redact($value);

                continue;
            }

            if (is_string($value)) {
                $clean[$key] = $this->redactString($value);

                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }

    /**
     * Scrub sensitive `key=value` / `key: value` patterns out of a free-form
     * string (e.g. an exception message that may echo request data), then mask
     * bare PII patterns (emails and long digit runs for NIK/NPWP/phone).
     */
    public function redactString(string $value): string
    {
        $pattern = '/\b('.implode('|', array_map(
            static fn (string $key): string => preg_quote($key, '/'),
            self::SENSITIVE,
        )).')\b\s*[:=]\s*("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[^\s,;]+)/i';

        $redacted = preg_replace($pattern, '$1=[redacted]', $value);
        $redacted = is_string($redacted) ? $redacted : $value;

        // Bare email addresses.
        $masked = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[redacted-email]', $redacted);
        $redacted = is_string($masked) ? $masked : $redacted;

        // NIK (16 digits), NPWP (with dots/dashes), phone numbers (>=10 digits).
        $masked = preg_replace('/\b\d(?:[.\s-]?\d){9,}\b/', '[redacted-number]', $redacted);

        return is_string($masked) ? $masked : $redacted;
    }

    public function redactMessage(string $message, int $limit = 500): string
    {
        return Str::limit($this->redactString($message), $limit, '');
    }

    private function normalizeName(string $name): string
    {
        $trimmed = trim($name);

        return (string) preg_replace('/[^A-Za-z0-9_.\-]/', '', $trimmed);
    }
}
