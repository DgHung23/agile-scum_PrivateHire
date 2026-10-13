<?php
declare(strict_types=1);

namespace App\Core;

/** Collects field errors so each message can be shown next to its field (DoD S10). */
final class Validator
{
    private array $errors = [];

    public function __construct(private array $data)
    {
    }

    public function required(string $field, string $label): self
    {
        if (trim((string) ($this->data[$field] ?? '')) === '') {
            $this->errors[$field] ??= "$label is required.";
        }
        return $this;
    }

    public function email(string $field): self
    {
        $v = trim((string) ($this->data[$field] ?? ''));
        if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field] ??= 'Enter a valid email address.';
        }
        return $this;
    }

    /** UK mobile: 07xxxxxxxxx or +447xxxxxxxxx. */
    public function mobile(string $field): self
    {
        $v = trim((string) ($this->data[$field] ?? ''));
        if ($v !== '' && self::normaliseMobile($v) === null) {
            $this->errors[$field] ??= 'Enter a UK mobile number, for example 07700 900123.';
        }
        return $this;
    }

    public function minLength(string $field, int $min, string $label): self
    {
        if (mb_strlen((string) ($this->data[$field] ?? '')) < $min) {
            $this->errors[$field] ??= "$label must have at least $min characters.";
        }
        return $this;
    }

    public function add(string $field, string $message): self
    {
        $this->errors[$field] ??= $message;
        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    /** Store every mobile number in one format (+447...) so uniqueness checks work (A3). */
    public static function normaliseMobile(string $v): ?string
    {
        $digits = preg_replace('/[^0-9+]/', '', $v);
        if (preg_match('/^07\d{9}$/', $digits)) {
            return '+44' . substr($digits, 1);
        }
        if (preg_match('/^\+447\d{9}$/', $digits)) {
            return $digits;
        }
        return null;
    }
}
