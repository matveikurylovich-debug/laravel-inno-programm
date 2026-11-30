<?php

declare(strict_types=1);

namespace Ecommerce\PlatformKit\Laravel;

use Ecommerce\PlatformKit\Messaging\NonRetryableMessageException;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Contracts\MessageConsumer;
use Junges\Kafka\Facades\Kafka;
use Junges\Kafka\Message\Message;
use Throwable;

abstract class ConsumeKafkaCommand extends Command
{
    /**
     * Key in config('kafka.consumers').
     */
    abstract protected function consumerKey(): string;

    public function handle(): int
    {
        /** @var array{topics: list<string>, group: string, handler: class-string, dlq: string, retries?: int, retry_backoff_ms?: int}|null $cfg */
        $cfg = config('kafka.consumers.'.$this->consumerKey());
        if (! is_array($cfg)) {
            $this->error("Kafka consumer [{$this->consumerKey()}] is not configured.");

            return self::FAILURE;
        }

        $topics = array_map(
            static fn (string $topicKey): string => (string) config("kafka.topics.{$topicKey}", $topicKey),
            $cfg['topics'],
        );

        /** @var callable(ConsumerMessage, MessageConsumer): void $handler */
        $handler = $this->laravel->make($cfg['handler']);
        $retries = max(0, (int) ($cfg['retries'] ?? config('kafka.consumer_retries', 5)));
        $backoffMs = max(0, (int) ($cfg['retry_backoff_ms'] ?? config('kafka.consumer_retry_backoff_ms', 2000)));

        $dlq = $cfg['dlq'];
        Kafka::consumer($topics)
            ->withBrokers((string) config('kafka.brokers'))
            ->withConsumerGroupId($cfg['group'])
            ->withManualCommit()
            ->withOptions(['auto.offset.reset' => (string) config('kafka.offset_reset', 'earliest')])
            ->withHandler(static function (ConsumerMessage $message, MessageConsumer $consumer) use ($handler, $retries, $backoffMs, $dlq): void {
                $attempt = 0;

                while (true) {
                    try {
                        $handler($message, $consumer);
                        $consumer->commit($message);

                        return;
                    } catch (Throwable $exception) {
                        $giveUp = $exception instanceof NonRetryableMessageException
                            || str_ends_with($exception::class, 'NonRetryableException')
                            || $attempt >= $retries;
                        if ($giveUp) {
                            self::publishRedacted($dlq, $message);
                            $consumer->commit($message);

                            return;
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

        return self::SUCCESS;
    }

    private static function publishRedacted(string $dlq, ConsumerMessage $message): void
    {
        $body = $message->getBody();
        Kafka::publish()
            ->onTopic($dlq)
            ->withMessage(new Message(
                body: self::redact(is_array($body) ? $body : ['payload' => $body]),
                key: is_string($message->getKey()) ? $message->getKey() : null,
            ))
            ->send();
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function redact(array $value): array
    {
        $clean = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && in_array($key, ['code', 'reset_url', 'verification_url'], true)) {
                continue;
            }
            $clean[$key] = is_array($item) ? self::redact($item) : $item;
        }

        return $clean;
    }
}
