<?php

declare(strict_types=1);

namespace App\Services\Outbox;

use App\Models\CatalogOutbox;
use Illuminate\Support\Facades\Log;

final class OutboxLag
{
    public function seconds(): int
    {
        $oldest = CatalogOutbox::query()
            ->whereNull('published_at')
            ->whereNull('dead_at')
            ->orderBy('id')
            ->first();

        if ($oldest === null) {
            return 0;
        }

        return (int) abs(now()->diffInSeconds($oldest->created_at));
    }

    public function limit(): int
    {
        return max(1, (int) config('inventory.outbox_lag_seconds', 120));
    }

    public function alertIfExceeded(): int
    {
        $lag = $this->seconds();
        if ($lag > $this->limit()) {
            Log::error('Catalog outbox отстаёт', ['seconds' => $lag]);
        }

        return $lag;
    }
}
