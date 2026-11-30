<?php

declare(strict_types=1);

use App\Services\Outbox\OutboxLag;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::get('/ready', function (OutboxLag $lag): JsonResponse {
    $seconds = $lag->alertIfExceeded();
    if ($seconds > $lag->limit()) {
        return response()->json(['ready' => false, 'outbox_lag_seconds' => $seconds], 503);
    }

    return response()->json(['ready' => true, 'outbox_lag_seconds' => $seconds]);
});
