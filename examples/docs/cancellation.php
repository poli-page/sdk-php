<?php

require __DIR__ . '/../../vendor/autoload.php';

use PoliPage\Exception\TimeoutException;
use PoliPage\PoliPage;
use PoliPage\RenderInput;

$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);

try {
    $pdf = $client->render->pdf(new RenderInput(
        project: 'billing',
        template: 'invoice',
        data: ['invoiceNumber' => 'INV-001'],
        timeout: 10.0,
    ));
} catch (TimeoutException $e) {
    error_log('render timed out: ' . $e->getMessage());
    throw $e;
}
