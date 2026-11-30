<?php

declare(strict_types=1);

use App\Models\CatalogOutbox;

it('reports not ready when the oldest unpublished catalog outbox row is too old', function (): void {
    config(['inventory.outbox_lag_seconds' => 30]);
    CatalogOutbox::query()->create([
        'topic' => 'catalog.events',
        'message_key' => 'product-1',
        'event' => 'stock.changed',
        'payload' => ['event' => 'stock.changed'],
        'created_at' => now()->subMinutes(5),
    ]);

    $this->get('/ready')->assertStatus(503)->assertJsonPath('ready', false);
});

it('reports ready when the catalog outbox has nothing waiting', function (): void {
    $this->get('/ready')->assertOk()->assertJsonPath('ready', true)->assertJsonPath('outbox_lag_seconds', 0);
});
