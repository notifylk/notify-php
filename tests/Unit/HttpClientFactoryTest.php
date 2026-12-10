<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use GuzzleHttp\Client as GuzzleClient;
use Http\Discovery\Exception\NotFoundException;
use Http\Mock\Client as MockClient;
use Notify\Internal\Curl\CurlClient;
use Notify\Internal\HttpClientFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Symfony\Component\HttpClient\Psr18Client as SymfonyPsr18Client;

final class HttpClientFactoryTest extends TestCase
{
    #[Test]
    public function it_falls_back_to_curl_when_discovery_finds_nothing(): void
    {
        $client = $this->create(static fn(): ClientInterface => throw new NotFoundException('No PSR-18 clients found'));

        self::assertInstanceOf(CurlClient::class, $client);
    }

    #[Test]
    public function it_recreates_a_discovered_guzzle_client_with_the_timeouts(): void
    {
        $client = $this->create(static fn(): ClientInterface => new GuzzleClient());

        self::assertInstanceOf(GuzzleClient::class, $client);
        $config = (new \ReflectionProperty(GuzzleClient::class, 'config'))->getValue($client);
        self::assertIsArray($config);
        self::assertSame(12.0, $config['timeout']);
        self::assertSame(3.0, $config['connect_timeout']);
    }

    #[Test]
    public function it_recreates_a_discovered_symfony_client_with_the_timeouts(): void
    {
        $client = $this->create(static fn(): ClientInterface => new SymfonyPsr18Client());

        self::assertInstanceOf(SymfonyPsr18Client::class, $client);
    }

    #[Test]
    public function it_keeps_any_other_discovered_client(): void
    {
        $other = new MockClient();

        self::assertSame($other, $this->create(static fn(): ClientInterface => $other));
    }

    #[Test]
    public function it_uses_php_http_discovery_by_default(): void
    {
        $factory = new Psr17Factory();

        self::assertInstanceOf(ClientInterface::class, HttpClientFactory::create(12.0, 3.0, $factory, $factory));
    }

    /**
     * @param \Closure(): ClientInterface $discover
     */
    private function create(\Closure $discover): ClientInterface
    {
        $factory = new Psr17Factory();

        return HttpClientFactory::create(12.0, 3.0, $factory, $factory, $discover);
    }
}
