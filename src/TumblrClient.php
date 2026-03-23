<?php

declare(strict_types=1);

namespace TumblrLikeExporter;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

final class TumblrClient
{
    private const USER_AGENT = 'Mozilla/5.0';
    private const LIKES_ENDPOINT = 'https://www.tumblr.com/api/v2/user/likes';

    /**
     * @var array<string, string>
     */
    private array $defaultHeaders;

    private ClientInterface $httpClient;
    private string $cookie;

    public function __construct(private readonly string $cookieFilePath, ?ClientInterface $httpClient = null)
    {
        $this->cookie = $this->readCookieFromFile($this->cookieFilePath);
        $this->defaultHeaders = [
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'application/json',
            'Referer' => 'https://www.tumblr.com/likes',
            'Origin' => 'https://www.tumblr.com',
            'X-Requested-With' => 'XMLHttpRequest',
            'Cookie' => $this->cookie,
        ];
        $this->httpClient = $httpClient ?? new Client([
            'allow_redirects' => true,
            'headers' => $this->defaultHeaders,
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
        $options = $this->mergeDefaultHeaders($options);

        try {
            $response = $this->httpClient->request($method, $url, $options);
        } catch (GuzzleException $exception) {
            throw new RuntimeException(sprintf('HTTP request failed for "%s": %s', $url, $exception->getMessage()), 0, $exception);
        }

        $statusCode = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($statusCode !== 200) {
            $this->logUnexpectedResponse($url, $statusCode, $body);
            throw new RuntimeException(sprintf('Tumblr returned HTTP %d for "%s".', $statusCode, $url));
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function mergeDefaultHeaders(array $options): array
    {
        $headers = $options['headers'] ?? [];
        if (!is_array($headers)) {
            $headers = [];
        }

        $options['headers'] = array_merge($this->defaultHeaders, $headers);

        return $options;
    }

    private function logUnexpectedResponse(string $url, int $statusCode, string $body): void
    {
        $normalizedBody = trim($body);
        if ($normalizedBody === '') {
            $normalizedBody = '[empty response body]';
        }

        fwrite(
            STDERR,
            sprintf(
                "[debug] Tumblr returned HTTP %d for \"%s\" with body:%s%s%s",
                $statusCode,
                $url,
                PHP_EOL,
                $normalizedBody,
                PHP_EOL,
            )
        );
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
