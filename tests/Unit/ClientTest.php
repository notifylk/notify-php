<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Client;
use Notify\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ClientTest extends ApiTestCase
{
    #[Test]
    public function it_sends_the_token_and_the_default_headers_to_the_default_base_url(): void
    {
        $this->http->addResponse($this->json(200, ['data' => ['name' => 'Acme Ltd']]));

        $response = $this->client()->transport()->request('GET', '/account');

        $request = $this->requests()[0];
        self::assertSame('https://api.notify.lk/v2/account', (string) $request->getUri());
        self::assertSame('Bearer ' . self::TOKEN, $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame(\sprintf('notifylk-php/%s php/%s', Client::VERSION, \PHP_VERSION), $request->getHeaderLine('User-Agent'));
        self::assertFalse($request->hasHeader('Content-Type'));
        self::assertSame(['name' => 'Acme Ltd'], $response->data());
        self::assertSame(self::REQUEST_ID, $response->requestId());
    }

    #[Test]
    public function it_uses_a_custom_base_url_and_encodes_the_query(): void
    {
        $this->client(['base_url' => 'https://api.staging.example/v2/'])->transport()->request('GET', 'messages', [
            'status' => 'delivered',
            'client_ref' => 'order 1/2',
            'channel' => null,
            'flag' => true,
        ]);

        self::assertSame(
            'https://api.staging.example/v2/messages?status=delivered&client_ref=order%201%2F2&flag=true',
            (string) $this->requests()[0]->getUri(),
        );
    }

    #[Test]
    public function it_sends_a_json_body(): void
    {
        $this->http->addResponse($this->json(201, ['data' => ['id' => 'ct_01JDQ3X7KC8M2N5P6R0T4VWXYZ']]));

        $this->client()->transport()->request('POST', '/contacts', json: ['phone' => '+94771234567', 'fname' => 'Kasun']);

        $request = $this->requests()[0];
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('{"phone":"+94771234567","fname":"Kasun"}', (string) $request->getBody());
        self::assertFalse($request->hasHeader('Idempotency-Key'));
    }

    #[Test]
    public function it_refuses_to_send_the_token_to_another_host(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->client()->transport()->request('GET', 'https://evil.example/v2/messages');
    }

    #[Test]
    public function it_rejects_timeouts_together_with_a_custom_http_client(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('configure the timeouts on that client');

        $this->client(['timeout' => 5]);
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('invalidOptions')]
    public function it_rejects_invalid_options(array $options): void
    {
        $this->expectException(\InvalidArgumentException::class);

        /** @var array{base_url?: string} $options */
        new Client(self::TOKEN, $options);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'unknown option' => [['timout' => 5]];
        yield 'base_url without scheme' => [['base_url' => 'api.notify.lk/v2']];
        yield 'zero timeout' => [['timeout' => 0]];
        yield 'negative connect_timeout' => [['connect_timeout' => -1]];
        yield 'negative max_retries' => [['max_retries' => -1]];
        yield 'string max_retries' => [['max_retries' => '2']];
        yield 'http_client of the wrong type' => [['http_client' => new \stdClass()]];
        yield 'sleeper not callable' => [['sleeper' => 'not a function']];
    }

    #[Test]
    public function it_rejects_an_empty_token(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Client(' ');
    }

    #[Test]
    public function it_discovers_an_http_client_when_none_is_given(): void
    {
        $client = new Client(self::TOKEN, ['timeout' => 5, 'connect_timeout' => 2]);

        self::assertSame('https://api.notify.lk/v2', $client->transport()->baseUrl());
    }
}
