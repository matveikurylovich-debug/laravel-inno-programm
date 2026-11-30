<?php

declare(strict_types=1);

return [
    'payment_ttl_minutes' => (int) env('ORDER_PAYMENT_TTL_MINUTES', 30),
    'reservation_ttl_minutes' => (int) env('CATALOG_RESERVATION_TTL_MINUTES', 45),
    'outbox_lag_seconds' => (int) env('CATALOG_OUTBOX_LAG_SECONDS', 120),
];
