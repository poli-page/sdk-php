<?php

use PoliPage\PoliPage;

$client = new PoliPage(
    apiKey: $_ENV['POLI_PAGE_API_KEY'],
    maxRetries: 0,
);
