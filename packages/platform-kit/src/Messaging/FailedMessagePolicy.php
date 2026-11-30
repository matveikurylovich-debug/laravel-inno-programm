<?php

declare(strict_types=1);

namespace Ecommerce\PlatformKit\Messaging;

use Throwable;

/**
 * Повтор инфраструктурной ошибки без коммита offset, затем DLQ.
 * Невалидный payload уходит в DLQ сразу.
 */
final class FailedMessagePolicy
{
    public function __construct(
        private readonly int $retries = 5,
        private readonly int $backoffMs = 0,
    ) {}

    /**
     * @param  callable(): void  $handler
     * @param  callable(): void  $commit
     * @param  callable(Throwable): void  $dlq
     * @param  (callable(int): void)|null  $pause
     */
    public function deliver(callable $handler, callable $commit, callable $dlq, ?callable $pause = null): string
    {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $handler();
                $commit();

                return 'committed';
            } catch (Throwable $exception) {
                if ($this->stopsImmediately($exception) || $attempt > $this->retries) {
                    $dlq($exception);
                    $commit();

                    return 'dlq';
                }

                if ($this->backoffMs > 0 && $pause !== null) {
                    $pause($this->backoffMs);
                }
            }
        }
    }

    private function stopsImmediately(Throwable $exception): bool
    {
        $class = $exception::class;

        return str_ends_with($class, 'NonRetryableException')
            || str_ends_with($class, 'NonRetryableMessageException');
    }
}
