<?php

declare(strict_types=1);

namespace Notify\Tests\Integration;

use Notify\Client;
use Notify\Exception\ApiConnectionException;
use Notify\Internal\HttpClientFactory;
use Notify\Tests\Support\RunsBuiltInServer;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Symfony\Component\HttpClient\Psr18Client as SymfonyPsr18Client;

/**
 * Symfony's Psr18Client streams the body lazily, so a timeout can hit while
 * the SDK reads it. That must become a retried ApiConnectionException, not a
 * PHP warning and a truncated body. (BodyReadTest covers that it is retried.)
 */
final class LazyBodyTimeoutTest extends TestCase
{
    use RunsBuiltInServer;

    #[Test]
    public function a_timeout_while_reading_a_lazy_body_is_a_connection_error(): void
    {
        $factory = new Psr17Factory();
        $http = HttpClientFactory::create(1.0, 1.0, $factory, $factory, static fn(): ClientInterface => new SymfonyPsr18Client());
        $client = new Client('nlk_test', ['base_url' => self::$baseUrl, 'http_client' => $http, 'max_retries' => 0]);

        $started = microtime(true);

        try {
            $client->transport()->request('GET', '/slow-body');
            self::fail('The body read did not time out.');
        } catch (ApiConnectionException $exception) {
            self::assertStringContainsString('response body', $exception->getMessage());
        }

        self::assertLessThan(2.5, microtime(true) - $started);
    }
}
