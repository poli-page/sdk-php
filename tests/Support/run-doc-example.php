<?php

declare(strict_types=1);

/**
 * Runs one documentation example in its own process, against a mock server.
 *
 *   php run-doc-example.php <example.php> <renders> [<argument>…]
 *
 * The example's requests go to POLI_PAGE_BASE_URL: the SDK's default base URL
 * is replaced by it. A fragment of a page finds here the `$client` the
 * surrounding application would give it. Once the example has run,
 * `render->document()` is called <renders> times on its `$client`, so the
 * hooks and the logger it wired get something to report.
 *
 * Any warning or notice stops the run.
 */

use PoliPage\PoliPage;
use PoliPage\PoliPageException;
use PoliPage\RenderInput;

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

require __DIR__ . '/../../vendor/autoload.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    // A deprecation inside a dependency is not the example's.
    if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0 && str_contains($file, 'vendor')) {
        return true;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

/**
 * @param list<string> $arguments
 */
function runExample(array $arguments): void
{
    [, $example, $renders] = $arguments;

    $apiKey = (string) getenv('POLI_PAGE_API_KEY');
    $baseUrl = (string) getenv('POLI_PAGE_BASE_URL');
    $_ENV['POLI_PAGE_API_KEY'] = $apiKey;

    $constants = (string) file_get_contents(__DIR__ . '/../../src/Internal/Constants.php');
    $constants = str_replace("'https://api.poli.page'", var_export($baseUrl, true), $constants, $count);
    if ($count !== 1) {
        throw new RuntimeException('Cannot redirect the default base URL of the SDK');
    }
    eval(substr($constants, strlen('<?php')));

    $client = new PoliPage(apiKey: $apiKey, retryDelay: 0.0);
    $input = new RenderInput(project: 'billing', template: 'invoice', data: []);

    $argv = [$example, ...array_slice($arguments, 3)];
    require $example;

    for ($i = 0; $i < (int) $renders; $i++) {
        try {
            $client->render->document($input);
        } catch (PoliPageException) {
            // What the hooks and the logger said about it is what the test reads.
        }
    }
}

/** @var list<string> $argv */
runExample($argv);
