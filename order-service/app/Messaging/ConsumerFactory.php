<?php

declare(strict_types=1);

namespace App\Messaging;

use App\Exceptions\NonRetryableException;
use Ecommerce\PlatformKit\Messaging\EventEnvelope;
use Ecommerce\PlatformKit\Messaging\NonRetryableMessageException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Contracts\MessageConsumer;
use Junges\Kafka\Facades\Kafka;
use Throwable;

class ConsumerFactory
{
    /**
     * @param  callable(ConsumerMessage, MessageConsumer): void  $handler
     */
    public static function consume(string $topic, string $group, string $dlq, callable $handler): void
    {
        $retries = max(0, (int) config('kafka.failed_message_retries', 5));
        $backoffMs = max(0, (int) config('kafka.failed_message_backoff_ms', 2000));

        Kafka::consumer([$topic])
            ->withBrokers((string) config('kafka.brokers'))
            ->withConsumerGroupId($group)
            ->withManualCommit()
            ->withOptions([
                'auto.offset.reset' => (string) config('kafka.offset_reset', 'earliest'),
            ])
            ->withDlq($dlq)
            ->withHandler(static function (ConsumerMessage $message, MessageConsumer $consumer) use ($handler, $retries, $backoffMs): void {
                $eventId = self::eventId($message);
                $attempt = 0;

                while (true) {
                    try {
                        DB::transaction(function () use ($handler, $message, $consumer, $eventId): void {
                            if ($eventId !== null && DB::table('inbox_messages')->insertOrIgnore([
                                'event_id' => $eventId,
                                'processed_at' => now(),
                            ]) === 0) {
                                return;
                            }

                            $handler($message, $consumer);
                        });
                        $consumer->commit($message);

                        return;
                    } catch (NonRetryableException|NonRetryableMessageException $exception) {
                        throw $exception;
                    } catch (Throwable $exception) {
                        if ($attempt >= $retries) {
                            Log::warning('Сообщение Kafka исчерпало попытки и уйдёт в DLQ', [
                                'event_id' => $eventId,
                                'exception' => $exception,
                            ]);

                            throw $exception;
                        }

                        $attempt++;
                        if ($backoffMs > 0) {
                            Sleep::usleep($backoffMs * 1000);
                        }
                    }
                }
            })
            ->build()
            ->consume();
    }

    private static function eventId(ConsumerMessage $message): ?string
    {
        $body = $message->getBody();
        if (! is_array($body)) {
            return null;
        }

        $flat = EventEnvelope::flatten($body);
        $eventId = $flat['event_id'] ?? null;

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }
}
