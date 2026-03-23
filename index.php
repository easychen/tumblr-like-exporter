<?php

declare(strict_types=1);

use TumblrLikeExporter\DownloadService;
use TumblrLikeExporter\ExportService;
use TumblrLikeExporter\TumblrClient;

$projectRoot = __DIR__;

if (is_file($projectRoot . '/vendor/autoload.php')) {
    require $projectRoot . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class) use ($projectRoot): void {
        $prefix = 'TumblrLikeExporter\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relativeClass = substr($class, strlen($prefix));
        $path = $projectRoot . '/src/' . str_replace('\\', '/', $relativeClass) . '.php';
        if (is_file($path)) {
            require $path;
        }
    });
}

$command = $argv[1] ?? 'help';
$arguments = array_slice($argv, 2);

try {
    if (in_array($command, ['help', '--help', '-h'], true)) {
        printHelp();
        exit(0);
    }

    ensureGuzzleIsInstalled();

    $cookiePath = $projectRoot . '/cookie.txt';
    if (!is_file($cookiePath)) {
        throw new RuntimeException("Missing cookie.txt. Create it with your Tumblr session cookie before running commands.");
    }

    $cookie = trim((string) file_get_contents($cookiePath));
    if ($cookie === '') {
        throw new RuntimeException('cookie.txt is empty.');
    }

    $client = new TumblrClient($cookie);
    $exportService = new ExportService($client, $projectRoot);
    $downloadService = new DownloadService($client, $projectRoot);

    match ($command) {
        'export' => runExport($exportService, $arguments),
        'download' => $downloadService->downloadAll(),
        'save2txt' => fwrite(STDOUT, 'Saved URLs to ' . $exportService->saveUrlsAsText() . PHP_EOL),
        default => throw new InvalidArgumentException(sprintf('Unknown command "%s".', $command)),
    };
} catch (Throwable $throwable) {
    fwrite(STDERR, '[error] ' . $throwable->getMessage() . PHP_EOL);
    exit(1);
}

function ensureGuzzleIsInstalled(): void
{
    if (!class_exists(GuzzleHttp\Client::class)) {
        throw new RuntimeException('Guzzle is not installed. Run "composer install" before using export or download commands.');
    }
}

/**
 * @param list<string> $arguments
 */
function runExport(ExportService $exportService, array $arguments): void
{
    $includeVideos = in_array('video', $arguments, true) || in_array('--video', $arguments, true);
    $resume = in_array('--resume', $arguments, true);
    $blog = extractOptionValue($arguments, '--blog');

    if ($resume) {
        $startUrl = $exportService->getResumeUrl();
        if ($startUrl === null) {
            throw new RuntimeException('No next.txt file found to resume from.');
        }
    } elseif ($blog !== null && $blog !== '') {
        $startUrl = buildBlogUrl($blog);
    } else {
        $startUrl = 'https://www.tumblr.com/likes';
    }

    $exportService->export($startUrl, $includeVideos);
}

/**
 * @param list<string> $arguments
 */
function extractOptionValue(array $arguments, string $option): ?string
{
    foreach ($arguments as $index => $argument) {
        if ($argument === $option) {
            return $arguments[$index + 1] ?? null;
        }

        if (str_starts_with($argument, $option . '=')) {
            return substr($argument, strlen($option) + 1);
        }
    }

    return null;
}

function buildBlogUrl(string $blog): string
{
    $blog = trim($blog);
    if ($blog === '') {
        throw new InvalidArgumentException('The blog name cannot be empty.');
    }

    if (str_starts_with($blog, 'http://') || str_starts_with($blog, 'https://')) {
        return $blog;
    }

    return 'https://www.tumblr.com/liked/by/' . strtolower($blog);
}

function printHelp(): void
{
    $help = <<<'TXT'
Tumblr Like Exporter

Usage:
  php index.php export [video] [--blog=<name-or-url>] [--resume]
  php index.php download
  php index.php save2txt
  php index.php help

Commands:
  export     Export image URLs from your likes or a specific blog.
             Add "video" or --video to include video sources.
             Add --blog=<name> to export likes from a public Tumblr user.
             Add --resume to continue from next.txt.
  download   Download files listed in images.json into ./photos.
  save2txt   Export images.json to images.txt.
  help       Show this help message.
TXT;

    fwrite(STDOUT, $help . PHP_EOL);
}
