<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\HandlerStack;
use Http\Discovery\Exception\NotFoundException;
use Http\Mock\Client as MockClient;
use Notify\Internal\Curl\CurlClient;
use Notify\Internal\HttpClientFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Symfony\Component\HttpClient\HttpClient;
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
    public function it_adds_the_timeouts_to_a_discovered_guzzle_client_and_keeps_its_config(): void
    {
        $stack = HandlerStack::create();
        $discovered = new GuzzleClient(['handler' => $stack, 'proxy' => 'http://proxy.internal:3128', 'verify' => '/etc/ssl/company-ca.pem', 'timeout' => 99]);

        $client = $this->create(static fn(): ClientInterface => $discovered);

        self::assertInstanceOf(GuzzleClient::class, $client);
        self::assertNotSame($discovered, $client);
        self::assertSame(12.0, $client->getConfig('timeout'));
        self::assertSame(3.0, $client->getConfig('connect_timeout'));
        self::assertSame('http://proxy.internal:3128', $client->getConfig('proxy'));
        self::assertSame('/etc/ssl/company-ca.pem', $client->getConfig('verify'));
        self::assertSame($stack, $client->getConfig('handler'));
    }

    #[Test]
    public function it_adds_the_timeouts_to_a_discovered_symfony_client_and_keeps_its_options(): void
    {
        $discovered = new SymfonyPsr18Client(HttpClient::create(['proxy' => 'http://proxy.internal:3128', 'cafile' => '/etc/ssl/company-ca.pem', 'timeout' => 99]));

        $client = $this->create(static fn(): ClientInterface => $discovered);

        self::assertInstanceOf(SymfonyPsr18Client::class, $client);
        self::assertNotSame($discovered, $client);
        $options = self::symfonyOptions($client);
        self::assertSame(12.0, $options['timeout']);
        self::assertSame(12.0, $options['max_duration']);
        self::assertSame('http://proxy.internal:3128', $options['proxy']);
        self::assertSame('/etc/ssl/company-ca.pem', $options['cafile']);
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
     * @return array<string, mixed>
     */
    private static function symfonyOptions(SymfonyPsr18Client $client): array
    {
        $inner = (new \ReflectionProperty(SymfonyPsr18Client::class, 'client'))->getValue($client);
        self::assertIsObject($inner);
        $property = new \ReflectionProperty($inner, 'defaultOptions');
        $options = $property->getValue($inner);
        self::assertIsArray($options);

        /** @var array<string, mixed> $options */
        return $options;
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
