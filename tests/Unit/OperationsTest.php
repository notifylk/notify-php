<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Client;
use Notify\Model\Account;
use Notify\Model\ApiObject;
use Notify\Model\BulkSendResult;
use Notify\Model\Campaign;
use Notify\Model\Contact;
use Notify\Model\Deleted;
use Notify\Model\Group;
use Notify\Model\Message;
use Notify\Model\SendResult;
use Notify\Page;
use Notify\Tests\Support\ApiTestCase;
use Notify\Tests\Support\Spec;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Every operation in the spec, called through its SDK method with the
 * request from the spec's curl sample and a response built from the spec.
 */
final class OperationsTest extends ApiTestCase
{
    /**
     * Each spec operationId => [client property, method, result class]. A
     * list returns a Page of the class; a delete returns Deleted.
     */
    private const OPERATIONS = [
        'sendMessage' => ['messages', 'send', SendResult::class],
        'sendBulkMessages' => ['messages', 'sendBulk', BulkSendResult::class],
        'listMessages' => ['messages', 'list', Message::class],
        'getMessage' => ['messages', 'get', Message::class],
        'listCampaigns' => ['campaigns', 'list', Campaign::class],
        'getCampaign' => ['campaigns', 'get', Campaign::class],
        'cancelCampaign' => ['campaigns', 'cancel', Campaign::class],
        'getAccount' => ['account', 'get', Account::class],
        'listContacts' => ['contacts', 'list', Contact::class],
        'createContact' => ['contacts', 'create', Contact::class],
        'getContact' => ['contacts', 'get', Contact::class],
        'updateContact' => ['contacts', 'update', Contact::class],
        'patchContact' => ['contacts', 'patch', Contact::class],
        'deleteContact' => ['contacts', 'delete', Deleted::class],
        'listGroups' => ['groups', 'list', Group::class],
        'createGroup' => ['groups', 'create', Group::class],
        'getGroup' => ['groups', 'get', Group::class],
        'updateGroup' => ['groups', 'update', Group::class],
        'patchGroup' => ['groups', 'patch', Group::class],
        'deleteGroup' => ['groups', 'delete', Deleted::class],
    ];

    #[Test]
    public function every_spec_operation_has_an_sdk_method_named_after_it(): void
    {
        $operationIds = array_keys(Spec::operations());
        sort($operationIds);
        $mapped = array_keys(self::OPERATIONS);
        sort($mapped);

        self::assertSame($operationIds, $mapped, 'Every operationId in the spec must map to an SDK method, and only those.');

        $client = $this->client();
        foreach (self::OPERATIONS as $operationId => [$resource, $method]) {
            self::assertTrue(method_exists($this->resource($client, $resource), $method), "{$operationId}: {$resource}->{$method}() does not exist.");
            if (preg_match('/^[a-z]+/', $operationId, $verb) !== 1) {
                self::fail("{$operationId} does not start with a verb.");
            }
            self::assertStringStartsWith($verb[0], $method, "{$operationId}: the method should be named after the operationId.");
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function operations(): iterable
    {
        foreach (array_keys(Spec::operations()) as $operationId) {
            yield $operationId => [$operationId];
        }
    }

    #[Test]
    #[DataProvider('operations')]
    public function an_operation_sends_the_spec_request_and_parses_the_spec_response(string $operationId): void
    {
        self::assertArrayHasKey($operationId, self::OPERATIONS);
        [$resource, $method, $class] = self::OPERATIONS[$operationId];
        $operation = Spec::operations()[$operationId];
        $sample = Spec::curlSample($operationId);
        $isSend = \in_array(['$ref' => '#/components/parameters/IdempotencyKey'], (array) ($operation['operation']['parameters'] ?? []), true);
        [$status, $body] = Spec::successResponse($operationId);

        $this->http->addResponse($body === null
            ? (new Psr17Factory())->createResponse($status)->withHeader('X-Request-Id', self::REQUEST_ID)
            : $this->json($status, $body));

        $arguments = [];
        $id = null;
        if (str_contains($operation['path'], '{id}')) {
            if (preg_match('#/((?:msg|cmp|ct|grp)_[0-9A-Za-z]+)#', $sample['url'], $matches) !== 1) {
                self::fail("The curl sample of {$operationId} has no id.");
            }
            $id = $matches[1];
            $arguments[] = $id;
        }
        if (str_starts_with($operationId, 'list')) {
            parse_str((string) parse_url($sample['url'], \PHP_URL_QUERY), $query);
            $arguments[] = $query;
        } elseif ($sample['body'] !== null) {
            $arguments[] = $sample['body'];
        }
        if ($isSend) {
            $arguments[] = ['idempotency_key' => $sample['idempotencyKey']];
        }

        $call = [$this->resource($this->client(), $resource), $method];
        self::assertIsCallable($call);
        $result = $call(...$arguments);

        $requests = $this->requests();
        self::assertCount(1, $requests);
        $request = $requests[0];
        self::assertSame($operation['method'], $request->getMethod());
        self::assertSame($sample['method'], $request->getMethod());
        self::assertSame($sample['url'], (string) $request->getUri());
        if ($sample['body'] === null) {
            self::assertSame('', (string) $request->getBody());
            self::assertFalse($request->hasHeader('Content-Type'));
        } else {
            self::assertSame($sample['body'], json_decode((string) $request->getBody(), true));
            self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        }
        if ($isSend) {
            self::assertNotNull($sample['idempotencyKey']);
            self::assertSame($sample['idempotencyKey'], $request->getHeaderLine('Idempotency-Key'));
        } else {
            self::assertFalse($request->hasHeader('Idempotency-Key'), "{$operationId} is not a send and must not carry an Idempotency-Key.");
        }

        if ($class === Deleted::class) {
            self::assertInstanceOf(Deleted::class, $result);
            self::assertSame($id, $result->id());
            self::assertSame(self::REQUEST_ID, $result->requestId());

            return;
        }

        self::assertNotNull($body);
        if (str_starts_with($operationId, 'list')) {
            self::assertInstanceOf(Page::class, $result);
            self::assertSame(self::REQUEST_ID, $result->requestId());
            self::assertNotEmpty($result->items());
            $items = [];
            foreach ($result->items() as $item) {
                self::assertInstanceOf($class, $item);
                self::assertSame(self::REQUEST_ID, $item->requestId());
                $items[] = $item->toArray();
            }
            self::assertSame($body['data'], $items);

            return;
        }

        self::assertInstanceOf($class, $result);
        self::assertInstanceOf(ApiObject::class, $result);
        self::assertSame($body['data'], $result->toArray());
        self::assertSame(self::REQUEST_ID, $result->requestId());
    }

    private function resource(Client $client, string $name): object
    {
        $resource = (new \ReflectionProperty(Client::class, $name))->getValue($client);
        self::assertIsObject($resource);

        return $resource;
    }
}
