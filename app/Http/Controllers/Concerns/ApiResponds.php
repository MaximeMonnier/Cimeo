<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;

trait ApiResponds
{
    protected function apiSuccess(array $data = [], string $message = ''): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message] + $data);
    }

    protected function apiError(string $message, int $status = 400, ?string $code = null): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'code' => $code], $status);
    }
}
