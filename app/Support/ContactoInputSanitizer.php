<?php

namespace App\Support;

final class ContactoInputSanitizer
{
    public static function stripLineBreaks(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = str_replace(["\r\n", "\r", "\n", "\0"], '', $value);

        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? '';
    }

    public static function containsLineBreaks(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        return (bool) preg_match('/[\r\n]/', $value);
    }

    public static function normalizeEmail(string $email): string
    {
        $email = self::stripLineBreaks(mb_strtolower(trim($email))) ?? '';

        return mb_substr($email, 0, 254);
    }

    public static function isValidHeaderEmail(string $email): bool
    {
        if ($email === '' || self::containsLineBreaks($email)) {
            return false;
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function sanitizePlainText(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = self::stripLineBreaks($value) ?? '';
        $value = strip_tags($value);
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

        return mb_substr($value, 0, $max);
    }

    public static function sanitizeMultilineMessage(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = strip_tags($value);
        $normalized = preg_replace("/[ \t]+/u", ' ', $value) ?? '';
        $normalized = preg_replace("/\n{3,}/u", "\n\n", $normalized) ?? '';

        return mb_substr(trim($normalized), 0, $max);
    }

    /**
     * Display name for Reply-To (no line breaks, no angle brackets).
     */
    public static function sanitizeReplyToName(?string $value, int $max = 150): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $value = self::stripLineBreaks($value) ?? '';
        $value = strip_tags($value);
        $value = str_replace(['<', '>', '"'], '', $value);
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

        return mb_substr($value, 0, $max);
    }

    public static function sanitizeSubjectFragment(?string $value, int $max = 150): string
    {
        if ($value === null) {
            return '';
        }

        $value = self::stripLineBreaks($value) ?? '';
        $value = strip_tags($value);
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

        return mb_substr($value, 0, $max);
    }
}