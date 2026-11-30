<?php

declare(strict_types=1);

namespace App\Support;

final class SensitivePayload
{
    /**
     * Поля, которые можно хранить. Всё остальное, включая новые секретные ключи, отбрасывается.
     *
     * @var list<string>
     */
    private const array ALLOWED = [
        'event',
        'event_id',
        'event_type',
        'schema_version',
        'occurred_at',
        'producer',
        'user_id',
        'email',
        'name',
        'order_id',
        'store_id',
        'amount',
        'total_amount',
        'currency',
        'reason',
        'refunded_amount',
        'estimated_delivery',
        'expires_in',
        'ttl_minutes',
        'items',
        'product_id',
        'quantity',
        'price',
        'sku',
        'data',
    ];

    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public static function redact(array $payload): array
    {
        $clean = [];
        foreach ($payload as $key => $item) {
            if (is_int($key)) {
                $clean[] = is_array($item) ? self::redact($item) : $item;

                continue;
            }

            if (! in_array($key, self::ALLOWED, true)) {
                continue;
            }

            $clean[$key] = is_array($item) ? self::redact($item) : $item;
        }

        return $clean;
    }
}
