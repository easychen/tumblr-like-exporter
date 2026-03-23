<?php

declare(strict_types=1);

namespace TumblrLikeExporter;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

final class TumblrClient
{
    private ClientInterface $httpClient;

    public function __construct(private readonly string $cookie, ?ClientInterface $httpClient = null)
    {
        $this->httpClient = $httpClient ?? new Client([
            'allow_redirects' => true,
            'headers' => [
                'User-Agent' => 'TumblrLikeExporter/2.0 (+https://github.com/easychen/tumblr-like-exporter)',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Cookie' => $this->cookie,
            ],
            'http_errors' => false,
            'timeout' => 30,
        ]);
    }

    public function fetchPage(string $url): string
    {
        return $this->requestBody('GET', $url);
    }

    public function downloadBinary(string $url): string
    {
        return $this->requestBody('GET', $url, [
            'headers' => [
                'Accept' => '*/*',
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function requestBody(string $method, string $url, array $options = []): string
    {
        try {
            $response = $this->httpClient->request($method, $url, $options);
        } catch (GuzzleException $exception) {
            throw new RuntimeException(sprintf('HTTP request failed for "%s": %s', $url, $exception->getMessage()), 0, $exception);
        }

        $statusCode = $response->getStatusCode();
        if ($statusCode >= 400) {
            throw new RuntimeException(sprintf('Tumblr returned HTTP %d for "%s".', $statusCode, $url));
        }

        return (string) $response->getBody();
    }
}
