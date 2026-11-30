<?php

declare(strict_types=1);

namespace App\Exceptions;

use Ecommerce\PlatformKit\Http\ProvidesProblem;
use RuntimeException;

class TooManyOpenOrders extends RuntimeException implements ProvidesProblem
{
    public function __construct()
    {
        parent::__construct('Слишком много неоплаченных заказов. Завершите или отмените один из них.');
    }

    public function problemStatus(): int
    {
        return 429;
    }

    public function problemDetail(): string
    {
        return $this->getMessage();
    }

    /**
     * @return array<string, mixed>
     */
    public function problemErrors(): array
    {
        return [];
    }
}
