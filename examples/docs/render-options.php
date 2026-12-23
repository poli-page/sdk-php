<?php

require __DIR__ . '/../../vendor/autoload.php';

use PoliPage\Orientation;
use PoliPage\PageFormat;
use PoliPage\PoliPage;
use PoliPage\RenderInput;

$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);

$pdf = $client->render->pdf(new RenderInput(
    project: 'billing',
    template: 'invoice',
    data: ['invoiceNumber' => 'INV-001', 'total' => 1280],
    format: PageFormat::A4,
    orientation: Orientation::Portrait,
    locale: 'en-US',
));
