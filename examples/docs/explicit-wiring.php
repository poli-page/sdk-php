<?php

use GuzzleHttp\Client as GuzzleClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PoliPage\PoliPage;

$factory = new Psr17Factory();

$client = new PoliPage(
    apiKey: $_ENV['POLI_PAGE_API_KEY'],
    httpClient: new GuzzleClient(['timeout' => 60.0]),
    requestFactory: $factory,
    streamFactory: $factory,
);
