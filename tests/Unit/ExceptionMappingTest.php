<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Exception\ApiException;
use Notify\Exception\AuthenticationException;
use Notify\Exception\IdempotencyException;
use Notify\Exception\InsufficientBalanceException;
use Notify\Exception\NotFoundException;
use Notify\Exception\PermissionException;
use Notify\Exception\RateLimitException;
use Notify\Exception\ServerException;
use Notify\Exception\ValidationException;
use Notify\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ExceptionMappingTest extends ApiTestCase
{
    /**
     * Every code in the spec's "Errors" table, with the status it comes with.
     *
     * @return iterable<string, array{int, string, class-string<ApiException>}>
     */
    public static function documentedCodes(): iterable
    {
        yield 'invalid_json' => [400, 'invalid_json', ApiException::class];
        yield 'invalid_idempotency_key' => [400, 'invalid_idempotency_key', IdempotencyException::class];
        yield 'bad_request' => [400, 'bad_request', ApiException::class];
        yield 'unauthenticated' => [401, 'unauthenticated', AuthenticationException::class];
        yield 'insufficient_balance' => [402, 'insufficient_balance', InsufficientBalanceException::class];
        yield 'account_inactive' => [403, 'account_inactive', PermissionException::class];
        yield 'api_access_not_enabled' => [403, 'api_access_not_enabled', PermissionException::class];
        yield 'insufficient_scope' => [403, 'insufficient_scope', PermissionException::class];
        yield 'phone_not_verified' => [403, 'phone_not_verified', PermissionException::class];
        yield 'sender_id_not_allowed' => [403, 'sender_id_not_allowed', PermissionException::class];
        yield 'forbidden' => [403, 'forbidden', PermissionException::class];
        yield 'not_found' => [404, 'not_found', NotFoundException::class];
        yield 'method_not_allowed' => [405, 'method_not_allowed', ApiException::class];
        yield 'idempotency_key_in_progress' => [409, 'idempotency_key_in_progress', IdempotencyException::class];
        yield 'idempotency_key_interrupted' => [409, 'idempotency_key_interrupted', IdempotencyException::class];
        yield 'campaign_not_cancellable' => [409, 'campaign_not_cancellable', ApiException::class];
        yield 'conflict' => [409, 'conflict', ApiException::class];
        yield 'payload_too_large' => [413, 'payload_too_large', ApiException::class];
        yield 'unsupported_media_type' => [415, 'unsupported_media_type', ApiException::class];
        yield 'validation_failed' => [422, 'validation_failed', ValidationException::class];
        yield 'unsupported_destination' => [422, 'unsupported_destination', ValidationException::class];
        yield 'invalid_sender_id' => [422, 'invalid_sender_id', ValidationException::class];
        yield 'no_valid_recipients' => [422, 'no_valid_recipients', ValidationException::class];
        yield 'idempotency_key_reused' => [422, 'idempotency_key_reused', IdempotencyException::class];
        yield 'rate_limited' => [429, 'rate_limited', RateLimitException::class];
        yield 'http_error' => [418, 'http_error', ApiException::class];
        yield 'server_error' => [500, 'server_error', ServerException::class];
        yield 'service_unavailable' => [503, 'service_unavailable', ServerException::class];
    }

    /**
     * @param class-string<ApiException> $class
     */
    #[Test]
    #[DataProvider('documentedCodes')]
    public function it_maps_each_documented_code_to_its_family(int $status, string $code, string $class): void
    {
        $exception = $this->caught($this->error($status, $code, 'The message from the envelope.'), maxRetries: 0);

        self::assertSame($class, $exception::class);
        self::assertSame($code, $exception->code());
        self::assertSame($status, $exception->status());
        self::assertSame($status, $exception->getCode());
        self::assertSame('The message from the envelope.', $exception->getMessage());
        self::assertSame(self::REQUEST_ID, $exception->requestId());
        self::assertSame(self::DOC_URL, $exception->docUrl());
        self::assertSame([self::REQUEST_ID], $exception->headers()['x-request-id']);
    }

    /**
     * @return iterable<string, array{int, class-string<ApiException>}>
     */
    public static function unknownCodes(): iterable
    {
        yield '400' => [400, ApiException::class];
        yield '401' => [401, AuthenticationException::class];
        yield '402' => [402, InsufficientBalanceException::class];
        yield '403' => [403, PermissionException::class];
        yield '404' => [404, NotFoundException::class];
        yield '409' => [409, ApiException::class];
        yield '422' => [422, ValidationException::class];
        yield '429' => [429, RateLimitException::class];
        yield '500' => [500, ServerException::class];
        yield '502' => [502, ServerException::class];
    }

    /**
     * @param class-string<ApiException> $class
     */
    #[Test]
    #[DataProvider('unknownCodes')]
    public function it_maps_an_unknown_code_by_http_status(int $status, string $class): void
    {
        $exception = $this->caught($this->error($status, 'a_code_added_later'), maxRetries: 0);

        self::assertSame($class, $exception::class);
        self::assertSame('a_code_added_later', $exception->code());
        self::assertSame($status, $exception->status());
    }

    #[Test]
    public function it_maps_a_response_without_an_envelope_by_http_status(): void
    {
        $response = (new \Nyholm\Psr7\Response(502, ['Content-Type' => 'text/html'], '<html>Bad Gateway</html>'));

        $exception = $this->caught($response, maxRetries: 0);

        self::assertSame(ServerException::class, $exception::class);
        self::assertNull($exception->code());
        self::assertNull($exception->requestId());
        self::assertSame(502, $exception->status());
        self::assertSame('The Notify.lk API returned HTTP 502.', $exception->getMessage());
        self::assertSame('<html>Bad Gateway</html>', $exception->response()?->body());
    }

    #[Test]
    public function the_request_id_comes_from_the_header(): void
    {
        $exception = $this->caught($this->error(404, 'not_found')->withHeader('X-Request-Id', 'from-the-header'));

        self::assertSame('from-the-header', $exception->requestId());
    }

    #[Test]
    public function a_validation_exception_exposes_its_fields(): void
    {
        $message = 'The to.0 field must be a valid phone number in E.164 format (e.g. +94771234567).';
        $exception = $this->caught($this->error(422, 'validation_failed', $message, ['fields' => ['to.0' => [$message]]]));

        self::assertInstanceOf(ValidationException::class, $exception);
        self::assertSame(['to.0' => [$message]], $exception->fields());
        self::assertSame([], $exception->details());
    }

    #[Test]
    public function details_are_exposed(): void
    {
        $exception = $this->caught($this->error(402, 'insufficient_balance', 'The account balance is not enough to submit this request. Please top up and try again.', ['details' => [
            'required' => ['amount' => '3.00', 'unit' => 'credit'],
            'available' => ['amount' => '1.00', 'unit' => 'credit'],
        ]]));

        self::assertInstanceOf(InsufficientBalanceException::class, $exception);
        self::assertSame(['amount' => '3.00', 'unit' => 'credit'], $exception->details()['required']);
    }

    #[Test]
    public function an_interrupted_send_lists_its_campaigns(): void
    {
        $exception = $this->caught($this->error(409, 'idempotency_key_interrupted', 'The original request was interrupted.', ['details' => ['campaign_ids' => [self::CAMPAIGN_ID]]]));

        self::assertInstanceOf(IdempotencyException::class, $exception);
        self::assertSame([self::CAMPAIGN_ID], $exception->campaignIds());
    }

    #[Test]
    public function a_rate_limit_exception_exposes_retry_after(): void
    {
        $exception = $this->caught($this->error(429, 'rate_limited', headers: ['Retry-After' => '30']), maxRetries: 0);

        self::assertInstanceOf(RateLimitException::class, $exception);
        self::assertSame(30, $exception->retryAfter());
    }

    #[Test]
    public function a_server_exception_exposes_retry_after(): void
    {
        $exception = $this->caught($this->error(503, 'service_unavailable', headers: ['Retry-After' => '3']), maxRetries: 0);

        self::assertInstanceOf(ServerException::class, $exception);
        self::assertSame(3, $exception->retryAfter());
    }

    #[Test]
    public function a_successful_response_that_is_not_json_throws(): void
    {
        $exception = $this->caught(new \Nyholm\Psr7\Response(200, [], 'not json'));

        self::assertSame(ApiException::class, $exception::class);
        self::assertSame(200, $exception->status());
    }

    private function caught(\Psr\Http\Message\ResponseInterface $response, int $maxRetries = 2): ApiException
    {
        $this->http->addResponse($response);

        try {
            $this->client(['max_retries' => $maxRetries])->transport()->request('POST', '/messages', json: ['to' => '+94771234567'], isSend: true);
        } catch (ApiException $exception) {
            return $exception;
        }

        self::fail('No exception was thrown.');
    }
}
