<?php

declare(strict_types=1);

namespace TumblrLikeExporter;

use RuntimeException;

final class ExportService
{
    private const DEFAULT_MAX_PAGES = 100000;
    private const DEFAULT_DELAY_MICROSECONDS = 500000;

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
     * @return list<string>
     */
    public function export(string $startUrl, bool $includeVideos = false): array
    {
        $currentUrl = $startUrl;
        $visitedPages = 0;
        $this->images = [];

        while ($currentUrl !== null && $visitedPages < $this->maxPages) {
            $visitedPages++;
            $this->printLine(sprintf('Parsing page %d: %s', $visitedPages, $currentUrl));
            usleep($this->delayMicroseconds);

            $html = $this->client->fetchPage($currentUrl);
            $this->collectImages($html, $includeVideos);
            $this->persistImages();

            $currentUrl = $this->extractNextPageUrl($html);
            $this->persistNextPage($currentUrl);
        }

        if ($visitedPages >= $this->maxPages) {
            throw new RuntimeException(sprintf('Page limit of %d reached before export completed.', $this->maxPages));
        }

        $this->printLine(sprintf('Export complete with %d unique media URLs.', count($this->images)));

        return $this->images;
    }

    public function getResumeUrl(): ?string
    {
        $path = $this->path('next.txt');
        if (!is_file($path)) {
            return null;
        }

        $content = trim((string) file_get_contents($path));

        return $content !== '' ? $content : null;
    }

    public function saveUrlsAsText(): string
    {
        $images = $this->readJsonList('images.json');
        $path = $this->path('images.txt');

        file_put_contents($path, implode(PHP_EOL, $images) . PHP_EOL);

        return $path;
    }

    private function collectImages(string $html, bool $includeVideos): void
    {
        $patterns = [
            '/<a.+?href="(.+?)".+?class=".*?photoset_photo.*?"/is',
            '/data-big-photo="(.+?)"/is',
            '/<a\s*href="(.+?)"\s+class=".*?photoset_photo.*?"/is',
        ];

        if ($includeVideos) {
            $patterns[] = '/<video.+?src="(.+?)"/is';
        }

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $html, $matches) !== false && isset($matches[1])) {
                $this->images = $this->uniqueMerge($this->images, $matches[1]);
            }
        }
    }

    private function extractNextPageUrl(string $html): ?string
    {
        if (preg_match('/<a\s*id="next_page_link"\s+href="(.+?)"/is', $html, $matches) !== 1) {
            return null;
        }

        $nextPath = trim($matches[1]);
        if ($nextPath === '') {
            return null;
        }

        return str_starts_with($nextPath, 'http') ? $nextPath : 'https://www.tumblr.com' . $nextPath;
    }

    private function persistImages(): void
    {
        $existing = $this->readJsonList('images.json');
        $allImages = $this->uniqueMerge($existing, $this->images);
        file_put_contents($this->path('images.json'), json_encode($allImages, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->images = $allImages;
    }

    private function persistNextPage(?string $url): void
    {
        $path = $this->path('next.txt');

        if ($url === null) {
            if (is_file($path)) {
                unlink($path);
            }

            return;
        }

        file_put_contents($path, $url . PHP_EOL);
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
     * @param list<string> $first
     * @param list<string> $second
     * @return list<string>
     */
    private function uniqueMerge(array $first, array $second): array
    {
        return array_values(array_unique(array_merge($first, array_map('strval', $second))));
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
