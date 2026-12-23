<?php

require __DIR__ . '/../../vendor/autoload.php';

use PoliPage\PoliPage;

$client = new PoliPage(
    apiKey: $_ENV['POLI_PAGE_API_KEY'],
    baseUrl: $_ENV['POLI_PAGE_BASE_URL'] ?? 'https://api.poli.page',
);
