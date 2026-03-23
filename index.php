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
    $client = new TumblrClient($cookiePath);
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
    $resume = in_array('--resume', $arguments, true);
    $offsetOption = extractOptionValue($arguments, '--offset');

    if ($resume) {
        $offset = $exportService->getResumeOffset();
        if ($offset === null) {
            throw new RuntimeException('No resumable offset found in storage/data.json.');
        }
    } elseif ($offsetOption !== null && $offsetOption !== '') {
        if (!is_numeric($offsetOption)) {
            throw new InvalidArgumentException('The --offset value must be numeric.');
        }

        $offset = (int) $offsetOption;
    } else {
        $offset = 0;
    }

    $exportService->export($offset);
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

function printHelp(): void
{
    $help = <<<'TXT'
Tumblr Like Exporter

Usage:
  php index.php export [--offset=<number>] [--resume]
  php index.php download
  php index.php save2txt
  php index.php help

Commands:
  export     Export likes data from Tumblr's API into storage/data.json.
             Add --offset=<number> to start from a specific API offset.
             Add --resume to continue from the next saved offset.
  download   Download images from storage/data.json into storage/images/.
  save2txt   Export images.json to images.txt.
  help       Show this help message.
TXT;

    fwrite(STDOUT, $help . PHP_EOL);
}
