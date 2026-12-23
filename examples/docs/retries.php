<?php

require __DIR__ . '/../../vendor/autoload.php';

use PoliPage\PoliPage;
use PoliPage\RenderInput;

$client = new PoliPage(
    apiKey: $_ENV['POLI_PAGE_API_KEY'],
    maxRetries: 4,
    retryDelay: 0.25,
);

$pdf = $client->render->pdf(new RenderInput(
    project: 'billing',
    template: 'invoice',
    data: ['invoiceNumber' => 'INV-001', 'total' => 1280],
));
