<?php

declare(strict_types=1);

use App\Messaging\ConsumerFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Junges\Kafka\Facades\Kafka;
use Junges\Kafka\Message\ConsumedMessage;

function inboxMessage(string $eventId): ConsumedMessage
{
    return new ConsumedMessage(
        topicName: 'order.events',
        partition: 0,
        headers: [],
        body: ['event_id' => $eventId, 'event' => 'order.created'],
        key: $eventId,
        offset: 1,
        timestamp: 1,
    );
}

it('records an event id in the same transaction as the handler', function (): void {
    Sleep::fake();
    config(['kafka.failed_message_retries' => 0]);
    Kafka::shouldReceiveMessages([inboxMessage('evt-1')]);

    $calls = 0;
    ConsumerFactory::consume('order.events', 'catalog-test', 'order.events.dlq', function () use (&$calls): void {
        $calls++;
        expect(DB::table('inbox_messages')->where('event_id', 'evt-1')->exists())->toBeTrue();
    });

    expect($calls)->toBe(1)
        ->and(DB::table('inbox_messages')->where('event_id', 'evt-1')->exists())->toBeTrue();
});

it('does not run the handler again for an event id that is already in the inbox', function (): void {
    Sleep::fake();
    config(['kafka.failed_message_retries' => 0]);
    DB::table('inbox_messages')->insert([
        'event_id' => 'evt-2',
        'processed_at' => now(),
    ]);
    Kafka::shouldReceiveMessages([inboxMessage('evt-2')]);

    $calls = 0;
    ConsumerFactory::consume('order.events', 'catalog-test', 'order.events.dlq', function () use (&$calls): void {
        $calls++;
    });

    expect($calls)->toBe(0);
});

it('rolls the inbox row back when the handler fails', function (): void {
    Sleep::fake();
    config(['kafka.failed_message_retries' => 0]);
    Kafka::shouldReceiveMessages([inboxMessage('evt-3')]);

    expect(function (): void {
        ConsumerFactory::consume('order.events', 'catalog-test', 'order.events.dlq', function (): void {
            throw new RuntimeException('handler failed');
        });
    })->toThrow(RuntimeException::class, 'handler failed');

    expect(DB::table('inbox_messages')->where('event_id', 'evt-3')->exists())->toBeFalse();
});
