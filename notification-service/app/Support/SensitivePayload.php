<?php

declare(strict_types=1);

namespace App\Support;

final class SensitivePayload
{
    /** @var list<string> */
    private const array KEYS = ['code', 'reset_url', 'verification_url'];

    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public static function redact(array $payload): array
    {
        $clean = [];
        foreach ($payload as $key => $item) {
            if (is_string($key) && in_array($key, self::KEYS, true)) {
                continue;
            }
            $clean[$key] = is_array($item) ? self::redact($item) : $item;
        }

        return $clean;
    }
}
