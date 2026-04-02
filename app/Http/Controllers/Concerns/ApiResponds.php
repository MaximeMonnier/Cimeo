<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;

trait ApiResponds
{
    protected function apiResult(bool $success, array $data = [], string $message = '', int $status = 200): JsonResponse
    {
        $payload = array_merge(['success' => $success, 'message' => $message], $data);

        return response()->json($payload, $status);
    }

    protected function apiSuccess(array $data = [], string $message = ''): JsonResponse
    {
        return $this->apiResult(true, $data, $message);
    }

    protected function apiError(string $message, int $status = 400, ?string $code = null): JsonResponse
    {
        return $this->apiResult(false, ['code' => $code], $message, $status);
    }
}
