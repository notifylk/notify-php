<?php

declare(strict_types=1);

namespace Notify\Internal;

use Notify\Exception\ApiException;
use Notify\Exception\AuthenticationException;
use Notify\Exception\IdempotencyException;
use Notify\Exception\InsufficientBalanceException;
use Notify\Exception\NotFoundException;
use Notify\Exception\PermissionException;
use Notify\Exception\RateLimitException;
use Notify\Exception\ServerException;
use Notify\Exception\ValidationException;
use Notify\Response;

/**
 * Turns an error response into the exception of its family.
 *
 * The error envelope's `code` decides. A code the SDK does not know (the API
 * may add codes) or a response without an envelope is mapped by HTTP status.
 *
 * @internal
 */
final class ExceptionFactory
{
    /** @var array<string, class-string<ApiException>> */
    private const CODES = [
        'unauthenticated' => AuthenticationException::class,
        'insufficient_balance' => InsufficientBalanceException::class,
        'account_inactive' => PermissionException::class,
        'api_access_not_enabled' => PermissionException::class,
        'insufficient_scope' => PermissionException::class,
        'phone_not_verified' => PermissionException::class,
        'sender_id_not_allowed' => PermissionException::class,
        'forbidden' => PermissionException::class,
        'not_found' => NotFoundException::class,
        'invalid_idempotency_key' => IdempotencyException::class,
        'idempotency_key_in_progress' => IdempotencyException::class,
        'idempotency_key_interrupted' => IdempotencyException::class,
        'idempotency_key_reused' => IdempotencyException::class,
        'validation_failed' => ValidationException::class,
        'unsupported_destination' => ValidationException::class,
        'invalid_sender_id' => ValidationException::class,
        'no_valid_recipients' => ValidationException::class,
        'rate_limited' => RateLimitException::class,
        'server_error' => ServerException::class,
        'service_unavailable' => ServerException::class,
        // Documented codes without a family of their own: bad_request, invalid_json,
        // method_not_allowed, campaign_not_cancellable, conflict, payload_too_large,
        // unsupported_media_type and http_error are thrown as ApiException itself.
        'bad_request' => ApiException::class,
        'invalid_json' => ApiException::class,
        'method_not_allowed' => ApiException::class,
        'campaign_not_cancellable' => ApiException::class,
        'conflict' => ApiException::class,
        'payload_too_large' => ApiException::class,
        'unsupported_media_type' => ApiException::class,
        'http_error' => ApiException::class,
    ];

    /** @var array<int, class-string<ApiException>> */
    private const STATUSES = [
        401 => AuthenticationException::class,
        402 => InsufficientBalanceException::class,
        403 => PermissionException::class,
        404 => NotFoundException::class,
        422 => ValidationException::class,
        429 => RateLimitException::class,
    ];

    public static function fromResponse(Response $response, ?string $idempotencyKey = null): ApiException
    {
        $error = self::error($response);
        $code = \is_string($error['code'] ?? null) ? $error['code'] : null;
        $message = \is_string($error['message'] ?? null) && $error['message'] !== ''
            ? $error['message']
            : \sprintf('The Notify.lk API returned HTTP %d.', $response->status());
        $requestId = $response->requestId()
            ?? (\is_string($error['request_id'] ?? null) ? $error['request_id'] : null);

        $class = self::classFor($code, $response->status());

        return new $class($message, $response->status(), $code, $error, $requestId, $response, $idempotencyKey);
    }

    /**
     * @return class-string<ApiException>
     */
    public static function classFor(?string $code, int $status): string
    {
        if ($code !== null && isset(self::CODES[$code])) {
            return self::CODES[$code];
        }

        if ($status >= 500) {
            return ServerException::class;
        }

        return self::STATUSES[$status] ?? ApiException::class;
    }

    /**
     * @return array<string, mixed>
     */
    private static function error(Response $response): array
    {
        $error = $response->json()['error'] ?? null;
        if (!\is_array($error)) {
            return [];
        }

        $result = [];
        foreach ($error as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }
}
