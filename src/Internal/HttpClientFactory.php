<?php

declare(strict_types=1);

namespace Notify\Internal;

use GuzzleHttp\Client as GuzzleClient;
use Http\Discovery\Exception as DiscoveryException;
use Http\Discovery\Psr18ClientDiscovery;
use Notify\Internal\Curl\CurlClient;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Symfony\Component\HttpClient\HttpClient as SymfonyHttpClient;
use Symfony\Component\HttpClient\Psr18Client as SymfonyPsr18Client;

/**
 * Finds the application's PSR-18 client and applies the SDK's timeouts to it.
 *
 * - Discovery (php-http/discovery) finds the installed client.
 * - Guzzle 7 and Symfony HttpClient are then created anew with the timeouts:
 *   Guzzle gets `timeout` and `connect_timeout`; Symfony gets `timeout` as its
 *   `max_duration` and idle `timeout` (it has no connect timeout of its own).
 * - Any other discovered client is used as it is, with its own timeouts.
 * - When discovery finds nothing, a small cURL client applies both timeouts.
 *
 * @internal
 */
final class HttpClientFactory
{
    /**
     * @param (\Closure(): ClientInterface)|null $discover finds a client; Psr18ClientDiscovery::find() by default
     */
    public static function create(
        float $timeout,
        float $connectTimeout,
        ResponseFactoryInterface $responseFactory,
        StreamFactoryInterface $streamFactory,
        ?\Closure $discover = null,
    ): ClientInterface {
        try {
            $client = $discover !== null ? $discover() : Psr18ClientDiscovery::find();
        } catch (DiscoveryException) {
            if (!\extension_loaded('curl')) {
                throw new \LogicException('No PSR-18 HTTP client was found and ext-curl is not available. Install guzzlehttp/guzzle or symfony/http-client, enable ext-curl, or pass a client as the "http_client" option.');
            }

            return new CurlClient($responseFactory, $streamFactory, $timeout, $connectTimeout);
        }

        if ($client instanceof GuzzleClient) {
            return new GuzzleClient(['timeout' => $timeout, 'connect_timeout' => $connectTimeout]);
        }

        if ($client instanceof SymfonyPsr18Client) {
            return new SymfonyPsr18Client(
                SymfonyHttpClient::create(['timeout' => $timeout, 'max_duration' => $timeout]),
                $responseFactory,
                $streamFactory,
            );
        }

        return $client;
    }
}
