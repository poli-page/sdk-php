<?php

declare(strict_types=1);

/**
 * Runs one documentation example in its own process, against a mock server.
 *
 *   php run-doc-example.php <example.php> <renders> [<argument>…]
 *
 * The example's requests go to POLI_PAGE_BASE_URL: the SDK's default base URL
 * is replaced by it. A fragment of a page finds here the variables and
 * functions the surrounding application would give it. Once the example has
 * run, `render->document()` is called <renders> times on its `$client`, so the
 * hooks and the logger it wired get something to report; each outcome is printed.
 *
 * Any warning or notice stops the run.
 */

use PoliPage\PoliPage;
use PoliPage\PoliPageException;
use PoliPage\RenderInput;
use Psr\Log\AbstractLogger;

ini_set('display_errors', 'stderr');
// `error_log()` goes to stderr, whatever log file the machine's php.ini names.
ini_set('error_log', '');
error_reporting(E_ALL);

require __DIR__ . '/../../vendor/autoload.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    // A deprecation inside a dependency is not the example's.
    if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0 && str_contains($file, 'vendor')) {
        return true;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

function refreshCredentials(): string
{
    return 'refreshCredentials';
}

function queueForLater(): string
{
    return 'queueForLater';
}

function showBanner(string $message): string
{
    return 'showBanner: ' . $message;
}

function show404(): string
{
    return 'show404';
}

function show410(): string
{
    return 'show410';
}

/**
 * @param list<string> $arguments
 */
function runExample(array $arguments): void
{
    [, $example, $renders] = $arguments;

    $apiKey = (string) getenv('POLI_PAGE_API_KEY');
    $baseUrl = (string) getenv('POLI_PAGE_BASE_URL');
    $_ENV['POLI_PAGE_API_KEY'] = $apiKey;
    $_ENV['POLI_PAGE_BASE_URL'] = $baseUrl;

    $constants = (string) file_get_contents(__DIR__ . '/../../src/Internal/Constants.php');
    $constants = str_replace("'https://api.poli.page'", var_export($baseUrl, true), $constants, $count);
    if ($count !== 1) {
        throw new RuntimeException('Cannot redirect the default base URL of the SDK');
    }
    eval(substr($constants, strlen('<?php')));

    $client = new PoliPage(apiKey: $apiKey, retryDelay: 0.0);
    $input = new RenderInput(project: 'billing', template: 'invoice', data: []);
    $documentId = '7c2e9a41-5b3d-4f8e-a1c6-2d9b0e4f7a53';
    $doc = (object) ['documentId' => $documentId];
    $e = new PoliPageException('Not found', PoliPageException::DOCUMENT_NOT_FOUND, 404);
    $db = (object) ['invoices' => new class () {
        /**
         * @param array<string, string> $where
         * @param array<string, string> $values
         */
        public function update(array $where, array $values): void
        {
            echo 'update ', $where['id'], ': ', $values['documentId'], "\n";
        }
    }];
    $log = $monolog = new class () extends AbstractLogger {
        /** @param array<array-key, mixed> $context */
        public function log(mixed $level, string|Stringable $message, array $context = []): void
        {
            echo is_string($level) ? $level : '?', ': ', $message, "\n";
        }
    };
    $sentry = new class () {
        public function capture(PoliPageException $error): void
        {
            echo 'captured: ', $error->errorCode, "\n";
        }
    };

    $argv = [$example, ...array_slice($arguments, 3)];
    $result = require $example;
    if (is_string($result)) {
        echo 'return: ', $result, "\n";
    }

    for ($i = 0; $i < (int) $renders; $i++) {
        try {
            echo 'rendered: ', $client->render->document($input)->documentId, "\n";
        } catch (PoliPageException $error) {
            echo 'render failed: ', $error->errorCode, "\n";
        }
    }
}

/** @var list<string> $argv */
runExample($argv);
