<?php

use PoliPage\PoliPage;

// Static factory — uses every default.
$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);

// Named-arg constructor — override what you need.
$client = new PoliPage(
    apiKey: $_ENV['POLI_PAGE_API_KEY'],
    baseUrl: 'https://api.poli.page',
    maxRetries: 3,
    timeout: 60.0,
    logger: $monolog,
);
