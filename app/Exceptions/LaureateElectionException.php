<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A laureate election rule refused the operation (spec §7.3, §8.6).
 *
 * The message is a translation key. JSON callers get the architecture §5.3
 * envelope; plain form submissions are redirected back with a visible error.
 */
class LaureateElectionException extends RuntimeException
{
    public function __construct(
        public readonly string $translationKey,
        public readonly string $errorCode = 'VALIDATION_FAILED',
        public readonly int $status = 422,
    ) {
        parent::__construct($translationKey);
    }

    public function report(): bool
    {
        return false;
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'data' => null,
                'meta' => ['request_id' => (string) Str::uuid()],
                'error' => [
                    'code' => $this->errorCode,
                    'message' => __($this->translationKey),
                    'details' => [],
                ],
            ], $this->status);
        }

        return back()->withErrors(['laureates' => __($this->translationKey)]);
    }
}
