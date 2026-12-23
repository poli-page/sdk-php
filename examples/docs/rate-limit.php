<?php

require __DIR__ . '/../../vendor/autoload.php';

use PoliPage\Exception\RateLimitException;
use PoliPage\PoliPage;
use PoliPage\PoliPageException;
use PoliPage\RenderInput;

$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);

try {
    $pdf = $client->render->pdf(new RenderInput(
        project: 'billing',
        template: 'invoice',
        data: ['invoiceNumber' => 'INV-001'],
    ));
} catch (RateLimitException $e) {
    // RATE_LIMIT_EXCEEDED outlasted the retries, or QUOTA_EXCEEDED /
    // OVERAGE_CAP_EXCEEDED, which the SDK never retries: queue the job for later.
    sleep(30);
    throw $e;
} catch (PoliPageException $e) {
    throw $e;
}
