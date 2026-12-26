<?php

declare(strict_types=1);

namespace Notify\Tests\Support;

use Http\Client\Exception\NetworkException;
use Http\Mock\Client as MockClient;
use Notify\Client;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A client wired to a mocked PSR-18 client, and fixtures taken from the
 * examples in the API v2 OpenAPI spec.
 */
abstract class ApiTestCase extends TestCase
{
    protected const TOKEN = 'nlk_test_token';

    protected const REQUEST_ID = '01a1bc72-a77a-7307-ad47-895ae96b51e4';

    protected const CAMPAIGN_ID = 'cmp_01JDQ3X7K9V2M8T4ZP6R0N5EWA';

    protected const MESSAGE_ID = 'msg_01JDQ3X7KB3M8T4ZP6R0N5EWAC';

    protected const DOC_URL = 'https://app.notify.lk/developers/playground';

    protected MockClient $http;

    /** @var list<float> */
    protected array $sleeps = [];

    protected function setUp(): void
    {
        $this->http = new MockClient(new Psr17Factory());
        $this->sleeps = [];
    }

    /**
     * @param array<string, mixed> $options
     */
    protected function client(array $options = []): Client
    {
        $factory = new Psr17Factory();

        /** @var array{base_url?: string, max_retries?: int} $options */
        return new Client(self::TOKEN, $options + [
            'http_client' => $this->http,
            'request_factory' => $factory,
            'stream_factory' => $factory,
            'sleeper' => function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        ]);
    }

    /**
     * @param array<mixed>          $body
     * @param array<string, string> $headers
     */
    protected function json(int $status, array $body, array $headers = []): ResponseInterface
    {
        $response = (new Psr17Factory())
            ->createResponse($status)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('X-Request-Id', self::REQUEST_ID)
            ->withBody((new Psr17Factory())->createStream(json_encode($body, \JSON_THROW_ON_ERROR)));

        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }

    /**
     * An error response in the spec's error envelope.
     *
     * @param array<string, mixed>  $extra   `fields` and `details`
     * @param array<string, string> $headers
     */
    protected function error(int $status, string $code, string $message = 'Something went wrong.', array $extra = [], array $headers = []): ResponseInterface
    {
        return $this->json($status, ['error' => [
            'code' => $code,
            'message' => $message,
            'request_id' => self::REQUEST_ID,
            'doc_url' => self::DOC_URL,
        ] + $extra], $headers);
    }

    protected function networkError(string $message = 'Connection timed out'): NetworkException
    {
        return new NetworkException($message, new Request('GET', 'https://api.notify.lk/v2/'));
    }

    /**
     * The `SendResult` of a `201` from `POST /messages`, from the spec's examples.
     */
    protected function sendResult(): ResponseInterface
    {
        return $this->json(201, ['data' => [
            'campaign' => ['id' => self::CAMPAIGN_ID, 'status' => 'queued'],
            'messages' => [['id' => self::MESSAGE_ID, 'to' => '+94771234567', 'status' => 'queued']],
        ]], ['Location' => 'https://api.notify.lk/v2/campaigns/' . self::CAMPAIGN_ID]);
    }

    /**
     * A message as `GET /messages/{id}` returns it, with the spec's example values.
     *
     * @return array<string, mixed>
     */
    protected function message(string $id = self::MESSAGE_ID): array
    {
        return [
            'id' => $id,
            'campaign_id' => self::CAMPAIGN_ID,
            'channel' => 'sms',
            'to' => '+94771234567',
            'from' => 'MyBrand',
            'body' => 'Hello!',
            'unicode' => false,
            'segments' => 1,
            'status' => 'delivered',
            'error' => null,
            'client_ref' => 'order-1234',
            'created_at' => '2026-07-10T09:30:00Z',
            'sent_at' => '2026-07-10T09:30:00Z',
            'delivered_at' => '2026-07-10T09:30:00Z',
        ];
    }

    /**
     * @return list<RequestInterface>
     */
    protected function requests(): array
    {
        return array_values($this->http->getRequests());
    }

    protected function send(Client $client, ?string $idempotencyKey = null): void
    {
        $client->transport()->request('POST', '/messages', json: ['from' => 'MyBrand', 'to' => '+94771234567', 'body' => 'Hello!'], isSend: true, idempotencyKey: $idempotencyKey);
    }
}
