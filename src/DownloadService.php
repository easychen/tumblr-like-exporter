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
        while ($this->downloadNextBatch()) {
        }
    }

    public function downloadNextBatch(): bool
    {
        $queuePath = $this->path('download.json');
        $imagesPath = $this->path('images.json');

        if (!is_file($queuePath)) {
            if (!is_file($imagesPath)) {
                throw new RuntimeException('images.json not found. Run the export command first.');
            }

            copy($imagesPath, $queuePath);
        }

        $queue = $this->readJsonList('download.json');
        if ($queue === []) {
            $this->printLine('No more files to download. Remove download.json to restart.');
            return false;
        }

        $batch = array_slice($queue, 0, $this->batchSize);
        $remaining = array_slice($queue, $this->batchSize);

        $photosDir = $this->path('photos');
        if (!is_dir($photosDir)) {
            mkdir($photosDir, 0777, true);
        }

        foreach ($batch as $url) {
            $targetFile = $photosDir . DIRECTORY_SEPARATOR . $this->resolveFilename($url);
            file_put_contents($targetFile, $this->client->downloadBinary($url));
            $this->printLine(sprintf('Downloaded %s', basename($targetFile)));
        }

        file_put_contents($queuePath, json_encode(array_values($remaining), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        if ($remaining === []) {
            $this->printLine('Image download finished.');
            return false;
        }

        $this->printLine(sprintf('%d files remaining in queue.', count($remaining)));
        return true;
    }

    private function resolveFilename(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $basename = is_string($path) ? basename($path) : '';

        if ($basename === '' || $basename === '.' || !str_contains($basename, '.')) {
            return uniqid('tumblr_', true) . '.bin';
        }

        return $basename;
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

    private function path(string $filename): string
    {
        return $this->projectRoot . DIRECTORY_SEPARATOR . $filename;
    }

    private function printLine(string $message): void
    {
        fwrite(STDOUT, $message . PHP_EOL);
    }
}
