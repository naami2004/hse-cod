<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Architecture §5.3 JSON envelope: `{data, meta, error}`.
 */
trait RespondsWithJson
{
    protected function ok(mixed $data = null, array $meta = []): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => array_merge(['request_id' => (string) Str::uuid()], $meta),
            'error' => null,
        ]);
    }

    protected function fail(string $code, string $message, int $status = 422, array $details = []): JsonResponse
    {
        return response()->json([
            'data' => null,
            'meta' => ['request_id' => (string) Str::uuid()],
            'error' => ['code' => $code, 'message' => $message, 'details' => $details],
        ], $status);
    }
}
