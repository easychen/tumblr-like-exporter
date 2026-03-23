<?php

declare(strict_types=1);

namespace TumblrLikeExporter;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

final class TumblrClient
{
    private const USER_AGENT = 'TumblrLikeExporter/2.0 (+https://github.com/easychen/tumblr-like-exporter)';
    private const LIKES_ENDPOINT = 'https://api.tumblr.com/v2/user/likes';

    private ClientInterface $httpClient;
    private string $cookie;

    public function __construct(private readonly string $cookieFilePath, ?ClientInterface $httpClient = null)
    {
        $this->cookie = $this->readCookieFromFile($this->cookieFilePath);
        $this->httpClient = $httpClient ?? new Client([
            'allow_redirects' => true,
            'headers' => [
                'User-Agent' => self::USER_AGENT,
                'Cookie' => $this->cookie,
            ],
            'http_errors' => false,
            'timeout' => 30,
        ]);
    }

    public function fetchPage(string $url): string
    {
        return $this->requestBody('GET', $url, [
            'headers' => [
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ],
        ]);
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
     * @return array<string, mixed>
     */
    public function getLikes(int $offset = 0): array
    {
        if ($offset < 0) {
            throw new RuntimeException('The likes offset cannot be negative.');
        }

        return $this->requestJson('GET', self::LIKES_ENDPOINT, [
            'headers' => [
                'Accept' => 'application/json',
            ],
            'query' => [
                'offset' => $offset,
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function requestJson(string $method, string $url, array $options = []): array
    {
        $body = $this->requestBody($method, $url, $options);
        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            throw new RuntimeException(sprintf('Tumblr returned invalid JSON for "%s".', $url));
        }

        return $decoded;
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

    private function readCookieFromFile(string $cookieFilePath): string
    {
        if (!is_file($cookieFilePath)) {
            throw new RuntimeException(sprintf('Missing cookie file at "%s".', $cookieFilePath));
        }

        $cookie = trim((string) file_get_contents($cookieFilePath));
        if ($cookie === '') {
            throw new RuntimeException(sprintf('The cookie file "%s" is empty.', $cookieFilePath));
        }

        return $cookie;
    }
}
