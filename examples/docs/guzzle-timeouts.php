<?php

use GuzzleHttp\Client as GuzzleClient;
use PoliPage\PoliPage;

$http = new GuzzleClient([
    'timeout' => 5.0,
    'connect_timeout' => 2.0,
]);

$client = new PoliPage(
    apiKey: $_ENV['POLI_PAGE_API_KEY'],
    httpClient: $http,
);
