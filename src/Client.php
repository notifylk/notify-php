<?php

declare(strict_types=1);

namespace Notify;

use Http\Discovery\Exception as DiscoveryException;
use Http\Discovery\Psr17FactoryDiscovery;
use Notify\Internal\HttpClientFactory;
use Notify\Internal\RetryPolicy;
use Notify\Internal\Transport;
use Notify\Resource\Account;
use Notify\Resource\Campaigns;
use Notify\Resource\Contacts;
use Notify\Resource\Groups;
use Notify\Resource\Messages;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * The Notify.lk API v2 client.
 *
 *     $notify = new Notify\Client(getenv('NOTIFY_API_TOKEN'));
 *     $result = $notify->messages->send(['from' => 'MyBrand', 'to' => '+94771234567', 'body' => 'Hello!']);
 */
final class Client
{
    /** The SDK version, sent in the User-Agent header. */
    public const VERSION = '2.0.0-beta.1';

    public const DEFAULT_BASE_URL = 'https://api.notify.lk/v2';

    /** Seconds allowed for each attempt of a request. */
    public const DEFAULT_TIMEOUT = 30.0;

    public const DEFAULT_CONNECT_TIMEOUT = 10.0;

    public const DEFAULT_MAX_RETRIES = 2;

    private const OPTIONS = [
        'base_url',
        'timeout',
        'connect_timeout',
        'max_retries',
        'http_client',
        'request_factory',
        'stream_factory',
        'response_factory',
        'sleeper',
    ];

    /** Send messages and track their delivery. */
    public readonly Messages $messages;

    /** Campaigns: the messages of one send, with delivery counts. */
    public readonly Campaigns $campaigns;

    /** The address book. */
    public readonly Contacts $contacts;

    /** Contact groups. */
    public readonly Groups $groups;

    /** The account behind the token, and its balance. */
    public readonly Account $account;

    private readonly Transport $transport;

    /**
     * @param string $token   an API v2 access token (`nlk_...`), sent as a bearer token
     * @param array{
     *     base_url?: string,
     *     timeout?: int|float,
     *     connect_timeout?: int|float,
     *     max_retries?: int,
     *     http_client?: ClientInterface,
     *     request_factory?: RequestFactoryInterface,
     *     stream_factory?: StreamFactoryInterface,
     *     response_factory?: ResponseFactoryInterface,
     *     sleeper?: callable(float): void,
     * } $options
     *
     * Options:
     * - `base_url`: the API base URL. Default `https://api.notify.lk/v2`.
     * - `timeout`: seconds allowed for each attempt of a request. Default 30.
     * - `connect_timeout`: seconds allowed to connect. Default 10.
     * - `max_retries`: retries after the first attempt, for failures that are
     *   safe to retry. Default 2; 0 turns retries off.
     * - `http_client`: a PSR-18 client to use instead of the discovered one.
     *   The SDK cannot change a client's timeouts through PSR-18, so with
     *   `http_client` you set timeouts on your client, and passing `timeout` or
     *   `connect_timeout` as well is an error.
     * - `request_factory`, `stream_factory`, `response_factory`: PSR-17
     *   factories. When not given, php-http/discovery picks them in its own
     *   order (nyholm/psr7, a dependency of the SDK, ranks high in it), not
     *   necessarily your application's. Pass your own factories here, or pin
     *   an implementation with the discovery plugin's `extra.discovery`
     *   setting in your composer.json.
     * - `sleeper`: called with the seconds to wait between retries. Default
     *   usleep(). Mainly for tests.
     *
     * Without `http_client`, the SDK discovers the application's PSR-18 client
     * with php-http/discovery. On Guzzle 7 and Symfony HttpClient 6.2+, the
     * SDK's `timeout` and `connect_timeout` (default 30 and 10 seconds) replace
     * the client's own timeouts; its other settings (proxy, CA bundle,
     * middleware) are kept. Another discovered client keeps its own timeouts.
     * When no client is installed, a built-in cURL client applies both.
     *
     * @throws \InvalidArgumentException for an empty token or an invalid option
     */
    public function __construct(string $token, array $options = [])
    {
        if (trim($token) === '') {
            throw new \InvalidArgumentException('The API token must not be empty.');
        }

        $unknown = array_diff(array_keys($options), self::OPTIONS);
        if ($unknown !== []) {
            throw new \InvalidArgumentException(\sprintf('Unknown option(s): %s. Supported: %s.', implode(', ', $unknown), implode(', ', self::OPTIONS)));
        }

        $baseUrl = $options['base_url'] ?? self::DEFAULT_BASE_URL;
        if (!\is_string($baseUrl) || preg_match('#^https?://[^/]+#i', $baseUrl) !== 1) {
            throw new \InvalidArgumentException('The "base_url" option must be an http or https URL.');
        }

        $timeout = self::seconds($options, 'timeout', self::DEFAULT_TIMEOUT);
        $connectTimeout = self::seconds($options, 'connect_timeout', self::DEFAULT_CONNECT_TIMEOUT);

        $maxRetries = $options['max_retries'] ?? self::DEFAULT_MAX_RETRIES;
        if (!\is_int($maxRetries) || $maxRetries < 0) {
            throw new \InvalidArgumentException('The "max_retries" option must be an integer of 0 or more.');
        }

        $requestFactory = self::option($options, 'request_factory', RequestFactoryInterface::class)
            ?? self::discover(static fn(): RequestFactoryInterface => Psr17FactoryDiscovery::findRequestFactory());
        $streamFactory = self::option($options, 'stream_factory', StreamFactoryInterface::class)
            ?? self::discover(static fn(): StreamFactoryInterface => Psr17FactoryDiscovery::findStreamFactory());

        $httpClient = self::option($options, 'http_client', ClientInterface::class);
        if ($httpClient !== null) {
            if (isset($options['timeout']) || isset($options['connect_timeout'])) {
                throw new \InvalidArgumentException('The "timeout" and "connect_timeout" options cannot be applied to a custom "http_client": configure the timeouts on that client instead.');
            }
        } else {
            $responseFactory = self::option($options, 'response_factory', ResponseFactoryInterface::class)
                ?? self::discover(static fn(): ResponseFactoryInterface => Psr17FactoryDiscovery::findResponseFactory());
            $httpClient = HttpClientFactory::create($timeout, $connectTimeout, $responseFactory, $streamFactory);
        }

        $sleeper = $options['sleeper'] ?? null;
        if ($sleeper !== null && !\is_callable($sleeper)) {
            throw new \InvalidArgumentException('The "sleeper" option must be callable.');
        }

        $this->transport = new Transport(
            $token,
            rtrim($baseUrl, '/'),
            $maxRetries,
            \sprintf('notifylk-php/%s php/%s', self::VERSION, \PHP_VERSION),
            $httpClient,
            $requestFactory,
            $streamFactory,
            new RetryPolicy(),
            $sleeper !== null
                ? \Closure::fromCallable($sleeper)
                : static function (float $seconds): void {
                    usleep((int) round($seconds * 1_000_000));
                },
        );

        $this->messages = new Messages($this->transport);
        $this->campaigns = new Campaigns($this->transport);
        $this->contacts = new Contacts($this->transport);
        $this->groups = new Groups($this->transport);
        $this->account = new Account($this->transport);
    }

    /**
     * The transport the resources send their requests through.
     *
     * @internal
     */
    public function transport(): Transport
    {
        return $this->transport;
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function seconds(array $options, string $name, float $default): float
    {
        $value = $options[$name] ?? $default;
        if ((!\is_int($value) && !\is_float($value)) || $value <= 0) {
            throw new \InvalidArgumentException(\sprintf('The "%s" option must be a number of seconds greater than 0.', $name));
        }

        return (float) $value;
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $options
     * @param class-string<T>      $type
     *
     * @return T|null
     */
    private static function option(array $options, string $name, string $type): ?object
    {
        $value = $options[$name] ?? null;
        if ($value === null) {
            return null;
        }
        if (!$value instanceof $type) {
            throw new \InvalidArgumentException(\sprintf('The "%s" option must be an instance of %s.', $name, $type));
        }

        return $value;
    }

    /**
     * @template T
     *
     * @param \Closure(): T $find
     *
     * @return T
     */
    private static function discover(\Closure $find): mixed
    {
        try {
            return $find();
        } catch (DiscoveryException $exception) {
            throw new \LogicException('No PSR-17 HTTP factories were found. Install one, for example nyholm/psr7 or guzzlehttp/psr7.', 0, $exception);
        }
    }
}
