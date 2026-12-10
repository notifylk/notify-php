<?php

declare(strict_types=1);

namespace Notify\Tests\Integration;

use Notify\Internal\Curl\CurlClient;
use Notify\Tests\Support\RunsBuiltInServer;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\NetworkExceptionInterface;

/**
 * Runs the cURL fallback client against PHP's built-in web server.
 */
#[RequiresPhpExtension('curl')]
final class CurlClientTest extends TestCase
{
    use RunsBuiltInServer;

    #[Test]
    public function it_sends_a_get_request_and_reads_the_response(): void
    {
        $factory = new Psr17Factory();
        $request = $factory->createRequest('GET', self::$baseUrl . '/account?a=1')
            ->withHeader('Authorization', 'Bearer nlk_test')
            ->withHeader('User-Agent', 'notifylk-php/test');

        $response = $this->client()->sendRequest($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('test-request-id', $response->getHeaderLine('X-Request-Id'));
        self::assertSame(['one', 'two'], $response->getHeader('X-Multi'));
        $body = json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('GET', $body['method']);
        self::assertSame('/account?a=1', $body['uri']);
        self::assertIsArray($body['headers']);
        self::assertSame('Bearer nlk_test', $body['headers']['authorization']);
        self::assertSame('notifylk-php/test', $body['headers']['user-agent']);
    }

    #[Test]
    public function it_sends_a_body_with_any_method(): void
    {
        $factory = new Psr17Factory();
        $request = $factory->createRequest('PATCH', self::$baseUrl . '/contacts/1')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($factory->createStream('{"fname":"Kasun"}'));

        $response = $this->client()->sendRequest($request);

        $body = json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('PATCH', $body['method']);
        self::assertSame('{"fname":"Kasun"}', $body['body']);
        self::assertIsArray($body['headers']);
        self::assertSame('application/json', $body['headers']['content-type']);
    }

    #[Test]
    public function it_sends_content_length_zero_on_a_write_without_a_body(): void
    {
        foreach (['POST', 'DELETE'] as $method) {
            $response = $this->client()->sendRequest((new Psr17Factory())->createRequest($method, self::$baseUrl . '/campaigns/1/cancel'));

            $body = json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR);
            self::assertIsArray($body);
            self::assertSame($method, $body['method']);
            self::assertIsArray($body['headers']);
            self::assertSame('0', $body['headers']['content-length'] ?? null, $method);
            self::assertArrayNotHasKey('content-type', $body['headers'], $method);
        }
    }

    #[Test]
    public function it_returns_error_statuses_as_responses(): void
    {
        $response = $this->client()->sendRequest((new Psr17Factory())->createRequest('GET', self::$baseUrl . '/missing'));

        self::assertSame(404, $response->getStatusCode());
    }

    #[Test]
    public function the_timeout_applies(): void
    {
        $started = microtime(true);

        try {
            $this->client(timeout: 1.0)->sendRequest((new Psr17Factory())->createRequest('GET', self::$baseUrl . '/slow'));
            self::fail('The request did not time out.');
        } catch (NetworkExceptionInterface $exception) {
            self::assertStringContainsString('cURL error 28', $exception->getMessage());
        }

        self::assertLessThan(2.5, microtime(true) - $started);
    }

    #[Test]
    public function a_refused_connection_is_a_network_error(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $this->expectException(NetworkExceptionInterface::class);

        $this->client()->sendRequest((new Psr17Factory())->createRequest('GET', 'http://' . $address . '/'));
    }

    private function client(float $timeout = 10.0): CurlClient
    {
        $factory = new Psr17Factory();

        return new CurlClient($factory, $factory, $timeout, 5.0);
    }
}
