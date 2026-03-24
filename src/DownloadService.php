<?php

declare(strict_types=1);

namespace TumblrLikeExporter;

use RuntimeException;

final class DownloadService
{
    public function __construct(
        private readonly TumblrClient $client,
        private readonly string $projectRoot,
        private readonly int $batchSize = 10,
    ) {
    }

    public function downloadAll(): void
    {
        $urls = $this->extractImageUrlsFromPosts($this->readStoredPosts());
        if ($urls === []) {
            throw new RuntimeException('No image URLs found in storage/data.json. Run the export command first.');
        }

        $imagesDir = $this->storagePath('images');
        if (!is_dir($imagesDir)) {
            mkdir($imagesDir, 0777, true);
        }

        foreach (array_chunk($urls, $this->batchSize) as $batchIndex => $batch) {
            $this->printLine(sprintf('Downloading batch %d with %d images', $batchIndex + 1, count($batch)));

            foreach ($batch as $url) {
                $targetFile = $imagesDir . DIRECTORY_SEPARATOR . $this->resolveFilename($url);
                if (is_file($targetFile)) {
                    $this->printLine(sprintf('Skipping existing file %s', basename($targetFile)));
                    continue;
                }

                file_put_contents($targetFile, $this->client->downloadBinary($url));
                $this->printLine(sprintf('Downloaded %s', basename($targetFile)));
            }
        }

        $this->printLine(sprintf('Image download finished with %d files in %s.', count($urls), $imagesDir));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readStoredPosts(): array
    {
        $path = $this->storagePath('data.json');
        if (!is_file($path)) {
            throw new RuntimeException('storage/data.json not found. Run the export command first.');
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            throw new RuntimeException('storage/data.json contains invalid JSON.');
        }

        $posts = $decoded['data'] ?? null;
        if (!is_array($posts)) {
            return [];
        }

        return array_values(array_filter($posts, static fn (mixed $post): bool => is_array($post)));
    }

    /**
     * @param list<array<string, mixed>> $posts
     * @return list<string>
     */
    private function extractImageUrlsFromPosts(array $posts): array
    {
        $urls = [];

        foreach ($posts as $post) {
            $this->collectImageUrls($post, $urls);
        }

        return array_values(array_unique($urls));
    }

    /**
     * @param array<string, mixed> $node
     * @param list<string> $urls
     */
    private function collectImageUrls(array $node, array &$urls): void
    {
        foreach ($node as $key => $value) {
            if (is_string($value) && $this->looksLikeImageUrl($key, $value)) {
                $urls[] = $value;
                continue;
            }

            if (!is_array($value)) {
                continue;
            }

            if ($this->isAssoc($value)) {
                $this->collectImageUrls($value, $urls);
                continue;
            }

            foreach ($value as $item) {
                if (is_array($item)) {
                    $this->collectImageUrls($item, $urls);
                }
            }
        }
    }

    private function looksLikeImageUrl(string|int $key, string $value): bool
    {
        if (!str_starts_with($value, 'http://') && !str_starts_with($value, 'https://')) {
            return false;
        }

        $normalizedKey = strtolower((string) $key);
        if (!in_array($normalizedKey, ['url', 'media_url', 'poster'], true)) {
            return false;
        }

        if (preg_match('/\.(?:jpe?g|png|gif|webp|bmp|svg)(?:\?.*)?$/i', $value) === 1) {
            return true;
        }

        return str_contains($value, 'media.tumblr.com') && !preg_match('/\.(?:mp4|mov|webm)(?:\?.*)?$/i', $value);
    }

    private function resolveFilename(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $basename = is_string($path) ? basename($path) : '';
        $extension = pathinfo($basename, PATHINFO_EXTENSION);

        if ($basename === '' || $basename === '.' || $extension === '') {
            $extension = $extension !== '' ? $extension : 'jpg';
            $basename = sprintf('tumblr_%s.%s', sha1($url), $extension);
        }

        return sprintf('%s_%s', substr(sha1($url), 0, 12), $basename);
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
