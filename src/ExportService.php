<?php

declare(strict_types=1);

namespace TumblrLikeExporter;

use RuntimeException;

final class ExportService
{
    private const DEFAULT_MAX_PAGES = 100000;
    private const DEFAULT_DELAY_MICROSECONDS = 500000;

    /**
     * @var list<array<string, mixed>>
     */
    private array $posts = [];

    /**
     * @var list<string>
     */
    private array $images = [];

    public function __construct(
        private readonly TumblrClient $client,
        private readonly string $projectRoot,
        private readonly int $maxPages = self::DEFAULT_MAX_PAGES,
        private readonly int $delayMicroseconds = self::DEFAULT_DELAY_MICROSECONDS,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function export(int $startOffset = 0): array
    {
        if ($startOffset < 0) {
            throw new RuntimeException('The export offset cannot be negative.');
        }

        $visitedPages = 0;
        $offset = $startOffset;
        $existingData = $this->readStoredData();
        $this->posts = $this->normalizePosts($existingData['data'] ?? []);
        $this->images = $this->readJsonList('images.json');

        $completed = false;

        while ($visitedPages < $this->maxPages) {
            $visitedPages++;
            $this->printLine(sprintf('Exporting likes page %d with offset %d', $visitedPages, $offset));
            usleep($this->delayMicroseconds);

            $payload = $this->client->getLikes($offset);
            $response = $payload['response'] ?? null;
            if (!is_array($response)) {
                throw new RuntimeException('Tumblr likes API returned an invalid response payload.');
            }

            $pagePosts = $this->normalizePosts($response['liked_posts'] ?? []);
            $pageSize = count($pagePosts);
            if ($pageSize === 0) {
                $this->persistData($payload, null, true);
                $completed = true;
                break;
            }

            $this->posts = $this->mergePosts($this->posts, $pagePosts);
            $this->images = $this->mergeStrings($this->images, $this->extractMediaUrlsFromPosts($pagePosts));

            $nextOffset = $offset + $pageSize;
            $likedCount = isset($response['liked_count']) ? (int) $response['liked_count'] : null;
            $completed = $likedCount !== null ? $nextOffset >= $likedCount : $pageSize === 0;

            $this->persistImages();
            $this->persistData($payload, $completed ? null : $nextOffset, $completed);

            if ($completed) {
                break;
            }

            $offset = $nextOffset;
        }

        if (!$completed && $visitedPages >= $this->maxPages) {
            throw new RuntimeException(sprintf('Page limit of %d reached before export completed.', $this->maxPages));
        }

        $this->printLine(sprintf('Export complete with %d liked posts saved.', count($this->posts)));

        return $this->posts;
    }

    public function getResumeOffset(): ?int
    {
        $data = $this->readStoredData();
        $nextOffset = $data['meta']['next_offset'] ?? null;

        if (!is_int($nextOffset) && !is_numeric($nextOffset)) {
            return null;
        }

        $offset = (int) $nextOffset;

        return $offset >= 0 ? $offset : null;
    }

    public function saveUrlsAsText(): string
    {
        $images = $this->readJsonList('images.json');
        $path = $this->path('images.txt');

        file_put_contents($path, implode(PHP_EOL, $images) . PHP_EOL);

        return $path;
    }

    /**
     * @return array{meta?: array<string, mixed>, data?: list<array<string, mixed>>, last_response?: array<string, mixed>}
     */
    private function readStoredData(): array
    {
        $path = $this->storagePath('data.json');
        if (!is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function persistData(array $payload, ?int $nextOffset, bool $completed): void
    {
        $storageDir = $this->storagePath();
        if (!is_dir($storageDir)) {
            mkdir($storageDir, 0777, true);
        }

        $response = $payload['response'] ?? [];
        $likedCount = is_array($response) && isset($response['liked_count']) ? (int) $response['liked_count'] : null;
        $data = [
            'meta' => [
                'completed' => $completed,
                'next_offset' => $nextOffset,
                'liked_count' => $likedCount,
                'exported_posts' => count($this->posts),
                'updated_at' => gmdate(DATE_ATOM),
            ],
            'data' => $this->posts,
            'last_response' => $payload,
        ];

        file_put_contents(
            $this->storagePath('data.json'),
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    private function persistImages(): void
    {
        file_put_contents($this->path('images.json'), json_encode($this->images, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param mixed $posts
     * @return list<array<string, mixed>>
     */
    private function normalizePosts(mixed $posts): array
    {
        if (!is_array($posts)) {
            return [];
        }

        return array_values(array_filter($posts, static fn (mixed $post): bool => is_array($post)));
    }

    /**
     * @param list<array<string, mixed>> $first
     * @param list<array<string, mixed>> $second
     * @return list<array<string, mixed>>
     */
    private function mergePosts(array $first, array $second): array
    {
        $merged = [];

        foreach (array_merge($first, $second) as $post) {
            $merged[$this->postKey($post)] = $post;
        }

        return array_values($merged);
    }

    /**
     * @param list<array<string, mixed>> $posts
     * @return list<string>
     */
    private function extractMediaUrlsFromPosts(array $posts): array
    {
        $urls = [];

        foreach ($posts as $post) {
            $this->collectMediaUrls($post, $urls);
        }

        return array_values(array_unique($urls));
    }

    /**
     * @param array<string, mixed> $node
     * @param list<string> $urls
     */
    private function collectMediaUrls(array $node, array &$urls): void
    {
        foreach ($node as $key => $value) {
            if (is_string($value) && $this->looksLikeMediaUrl($key, $value)) {
                $urls[] = $value;
                continue;
            }

            if (is_array($value)) {
                if ($this->isAssoc($value)) {
                    $this->collectMediaUrls($value, $urls);
                    continue;
                }

                foreach ($value as $item) {
                    if (is_array($item)) {
                        $this->collectMediaUrls($item, $urls);
                    }
                }
            }
        }
    }

    private function looksLikeMediaUrl(string|int $key, string $value): bool
    {
        if (!str_starts_with($value, 'http://') && !str_starts_with($value, 'https://')) {
            return false;
        }

        $normalizedKey = strtolower((string) $key);
        if (in_array($normalizedKey, ['url', 'media_url', 'poster', 'video_url'], true)) {
            return preg_match('/\.(?:jpe?g|png|gif|webp|bmp|svg|mp4|mov|webm)(?:\?.*)?$/i', $value) === 1
                || str_contains($value, 'media.tumblr.com');
        }

        return false;
    }

    /**
     * @param list<string> $first
     * @param list<string> $second
     * @return list<string>
     */
    private function mergeStrings(array $first, array $second): array
    {
        return array_values(array_unique(array_merge($first, $second)));
    }

    /**
     * @return list<string>
     */
    private function readJsonList(string $filename): array
    {
        $path = $this->path($filename);
        if (!is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(array_map('strval', $decoded), static fn (string $value): bool => $value !== ''));
    }

    /**
     * @param array<string, mixed> $post
     */
    private function postKey(array $post): string
    {
        $id = $post['id'] ?? $post['id_string'] ?? null;
        $blogName = $post['blog_name'] ?? (($post['blog'] ?? [])['name'] ?? 'unknown');

        return sprintf('%s:%s', (string) $blogName, (string) $id);
    }

    /**
     * @param array<mixed> $value
     */
    private function isAssoc(array $value): bool
    {
        if ($value === []) {
            return false;
        }

        return array_keys($value) !== range(0, count($value) - 1);
    }

    private function path(string $filename): string
    {
        return $this->projectRoot . DIRECTORY_SEPARATOR . $filename;
    }

    private function storagePath(string $filename = ''): string
    {
        $storageDir = $this->projectRoot . DIRECTORY_SEPARATOR . 'storage';

        return $filename === ''
            ? $storageDir
            : $storageDir . DIRECTORY_SEPARATOR . $filename;
    }

    private function printLine(string $message): void
    {
        fwrite(STDOUT, $message . PHP_EOL);
    }
}
