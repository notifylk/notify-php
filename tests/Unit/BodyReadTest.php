<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Exception\ApiConnectionException;
use Notify\Tests\Support\ApiTestCase;
use Notify\Tests\Support\FailingStreamWrapper;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\Attributes\Test;

final class BodyReadTest extends ApiTestCase
{
    #[Test]
    public function a_body_that_fails_to_read_is_retried_like_a_network_error(): void
    {
        $this->http->addResponse($this->failingResponse());
        $this->http->addResponse($this->json(200, ['data' => ['name' => 'Acme Ltd']]));

        $response = $this->client()->transport()->request('GET', '/account');

        self::assertSame(['name' => 'Acme Ltd'], $response->data());
        self::assertCount(2, $this->requests());
        self::assertCount(1, $this->sleeps);
    }

    #[Test]
    public function a_body_that_keeps_failing_becomes_a_connection_error(): void
    {
        $this->http->addResponse($this->failingResponse());

        try {
            $this->client(['max_retries' => 0])->transport()->request('GET', '/account');
            self::fail('No exception was thrown.');
        } catch (ApiConnectionException $exception) {
            self::assertStringContainsString('Idle timeout reached', $exception->getMessage());
            self::assertNull($exception->status());
        }
    }

    #[Test]
    public function a_body_shorter_than_its_content_length_is_retried(): void
    {
        $this->http->addResponse(new Response(200, ['Content-Type' => 'application/json', 'Content-Length' => '40'], '{"data":'));
        $this->http->addResponse($this->json(200, ['data' => ['name' => 'Acme Ltd']]));

        $response = $this->client()->transport()->request('GET', '/account');

        self::assertSame(['name' => 'Acme Ltd'], $response->data());
        self::assertCount(2, $this->requests());
    }

    #[Test]
    public function a_head_response_has_no_body_whatever_its_content_length(): void
    {
        $this->http->addResponse(new Response(200, ['Content-Length' => '40']));

        $response = $this->client()->transport()->request('HEAD', '/account');

        self::assertSame(200, $response->status());
        self::assertCount(1, $this->requests());
    }

    private function failingResponse(): Response
    {
        FailingStreamWrapper::register();
        $resource = fopen(FailingStreamWrapper::PROTOCOL . '://body', 'r');
        self::assertIsResource($resource);

        return new Response(200, ['Content-Type' => 'application/json'], Stream::create($resource));
    }
}
