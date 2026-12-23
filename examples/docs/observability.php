<?php

require __DIR__ . '/../../vendor/autoload.php';

use PoliPage\PoliPage;
use PoliPage\RenderInput;

$client = new PoliPage(
    apiKey: $_ENV['POLI_PAGE_API_KEY'],
    onRetry: fn ($event) => error_log(sprintf(
        '↻ retry #%d in %.0fms (%s)',
        $event->attempt,
        $event->delayMs,
        $event->reason->errorCode,
    )),
    onError: fn ($error) => error_log(sprintf(
        '✗ %s %s: %s',
        $error->errorCode,
        $error->requestId ?? '',
        $error->getMessage(),
    )),
);

$client->render->pdf(new RenderInput(
    project: 'billing',
    template: 'invoice',
    data: ['invoiceNumber' => 'INV-001'],
));
