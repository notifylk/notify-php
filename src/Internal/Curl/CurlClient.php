<?php

declare(strict_types=1);

namespace Notify\Internal\Curl;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * A minimal PSR-18 client on ext-curl, used only when discovery finds no
 * PSR-18 client in the application. It does not follow redirects.
 *
 * @internal
 */
final class CurlClient implements ClientInterface
{
    /**
     * @param float $timeout        seconds for the whole request
     * @param float $connectTimeout seconds to establish the connection
     */
    public function __construct(
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly float $timeout,
        private readonly float $connectTimeout,
    ) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $url = (string) $request->getUri();
        $method = $request->getMethod();
        if ($url === '' || $method === '') {
            throw new CurlNetworkException('The request has no URL or method.', $request);
        }

        $handle = curl_init();
        if ($handle === false) {
            throw new CurlNetworkException('Could not initialise cURL.', $request);
        }

        $body = (string) $request->getBody();

        // "Expect:" stops cURL from sending "Expect: 100-continue".
        $headerLines = ['Expect:'];
        if ($body === '' && !$request->hasHeader('Content-Type')) {
            // A bodiless POST, PUT, PATCH or DELETE is sent with empty
            // POSTFIELDS (below); "Content-Type:" stops cURL from adding
            // a form Content-Type to it.
            $headerLines[] = 'Content-Type:';
        }
        foreach ($request->getHeaders() as $name => $values) {
            $headerLines[] = $name . ': ' . implode(', ', $values);
        }

        /** @var list<array{0: string, 1: string}> $responseHeaders */
        $responseHeaders = [];
        $reasonPhrase = '';

        $options = [
            \CURLOPT_URL => $url,
            \CURLOPT_CUSTOMREQUEST => $method,
            \CURLOPT_HTTPHEADER => $headerLines,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_NOSIGNAL => true,
            \CURLOPT_TIMEOUT_MS => (int) ceil($this->timeout * 1000),
            \CURLOPT_CONNECTTIMEOUT_MS => (int) ceil($this->connectTimeout * 1000),
            \CURLOPT_PROTOCOLS => \CURLPROTO_HTTP | \CURLPROTO_HTTPS,
            \CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders, &$reasonPhrase): int {
                $trimmed = trim($line);
                if (preg_match('#^HTTP/\S+\s+\d{3}\s*(.*)$#', $trimmed, $matches) === 1) {
                    // A new status line (after a 100 Continue, for example) starts a new header block.
                    $responseHeaders = [];
                    $reasonPhrase = $matches[1];
                } elseif (str_contains($trimmed, ':')) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $responseHeaders[] = [trim($name), trim($value)];
                }

                return \strlen($line);
            },
        ];

        if ($method === 'HEAD') {
            $options[\CURLOPT_NOBODY] = true;
        }

        if ($body !== '' || !\in_array($method, ['GET', 'HEAD'], true)) {
            // An empty string still makes cURL send "Content-Length: 0", which
            // servers and proxies expect on a POST, PUT, PATCH or DELETE.
            $options[\CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($handle, $options);
        $result = curl_exec($handle);

        if (!\is_string($result)) {
            throw new CurlNetworkException(\sprintf('cURL error %d: %s', curl_errno($handle), curl_error($handle)), $request);
        }

        $response = $this->responseFactory->createResponse((int) curl_getinfo($handle, \CURLINFO_RESPONSE_CODE), $reasonPhrase);
        foreach ($responseHeaders as [$name, $value]) {
            $response = $response->withAddedHeader($name, $value);
        }

        return $response->withBody($this->streamFactory->createStream($result));
    }
}
