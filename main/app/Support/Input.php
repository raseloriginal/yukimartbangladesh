<?php

namespace App\Support;

/** Turns what people type into clean values. Bangla digits are already English here (see EnglishDigits). */
final class Input
{
    private const BANGLA = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    public static function digits(string $text): string
    {
        return str_replace(self::BANGLA, range(0, 9), $text);
    }

    /** Whole taka to paisa. Accepts ৳1,25,000. Null when it is not a whole amount. */
    public static function taka(mixed $value): ?int
    {
        $text = preg_replace('/[৳,\s]/u', '', self::digits((string) $value));

        return preg_match('/^\d{1,8}$/', $text) ? (int) $text * 100 : null;
    }

    /** +8801..., 8801... and 01XXX-XXXXXX all become 01XXXXXXXXX. */
    public static function phone(mixed $value): string
    {
        return preg_replace('/^(00)?880?(?=1)/', '0', preg_replace('/\D/', '', self::digits((string) $value)));
    }

    /** Generated passwords are digits shown in groups, so spaces and dashes are ignored. */
    public static function password(mixed $value): string
    {
        return preg_replace('/[\s-]/', '', self::digits((string) $value));
    }
}
