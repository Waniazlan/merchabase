<?php
declare(strict_types=1);
namespace Merchabase;

final class Validation
{
    public static function fields(array $input, array $allowed, array $required = []): void
    {
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown) {
            throw new ApiError(422, 'Unknown fields.', ['fields' => array_values($unknown)]);
        }
        foreach ($required as $key) {
            if (!array_key_exists($key, $input) || $input[$key] === null) {
                throw new ApiError(422, 'Required field is missing.', ['field' => $key]);
            }
        }
    }

    public static function text(mixed $value, string $field, int $max, bool $required = false): ?string
    {
        if ($value === null && !$required) {
            return null;
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new ApiError(422, 'Expected text.', ['field' => $field]);
        }
        $value = trim($value);
        if (($required && $value === '') || mb_strlen($value) > $max || str_contains($value, "\0")) {
            throw new ApiError(422, 'Text is empty or exceeds the allowed length.', ['field' => $field, 'max_length' => $max]);
        }
        return $value === '' ? null : $value;
    }

    public static function id(mixed $value, string $field = 'id'): string
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,27}$/D', (string) $value)) {
            throw new ApiError(422, 'Expected a positive integer ID.', ['field' => $field]);
        }
        return (string) $value;
    }

    public static function decimal(mixed $value, string $field, bool $positive = false): string
    {
        // Decimal strings avoid irreversible JSON/PHP floating-point rounding.
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^(0|[1-9][0-9]*)(\.[0-9]+)?$/D', (string) $value)) {
            throw new ApiError(422, 'Use a non-negative decimal string (or integer).', ['field' => $field]);
        }
        $number = (string) $value;
        $digits = str_replace('.', '', $number);
        if (strlen($digits) > 38 || ($positive && trim($digits, '0') === '')) {
            throw new ApiError(422, 'Number is outside the permitted range.', ['field' => $field]);
        }
        return $number;
    }

    public static function date(mixed $value, string $field): string
    {
        if (!is_string($value) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) {
            throw new ApiError(422, 'Use YYYY-MM-DD.', ['field' => $field]);
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));
        if (!checkdate($month, $day, $year)) {
            throw new ApiError(422, 'Invalid calendar date.', ['field' => $field]);
        }
        return $value;
    }
}
