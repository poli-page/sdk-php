<?php

require __DIR__ . '/../../vendor/autoload.php';

use PoliPage\PoliPage;

$client = new PoliPage(
    apiKey: $_ENV['POLI_PAGE_API_KEY'],
    timeout: 30.0,
    maxRetries: 3,
    retryDelay: 0.25,
    onRetry: fn ($event) => error_log(sprintf('retry #%d in %.0fms', $event->attempt, $event->delayMs)),
    onError: fn ($error) => error_log(sprintf('terminal: %s', $error->errorCode)),
);
