<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class McpRateLimitResponse
{
    public static function fromException(Request $request, ThrottleRequestsException $exception): JsonResponse
    {
        $headers = $exception->getHeaders();
        $retryHeader = $headers['Retry-After'] ?? null;
        $retryAfter = is_numeric($retryHeader) ? max(1, (int) $retryHeader) : 1;
        $id = $request->json('id');

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => is_int($id) || (is_string($id) && strlen($id) <= 256) ? $id : null,
            'error' => [
                'code' => -32000,
                'message' => 'MCP request rate limit exceeded.',
                'data' => [
                    'type' => 'rate_limited',
                    'retryable' => true,
                    'retry_after' => $retryAfter,
                ],
            ],
        ], Response::HTTP_TOO_MANY_REQUESTS, [
            'Retry-After' => (string) $retryAfter,
            'Cache-Control' => 'no-store, private',
        ] + $headers);
    }
}
