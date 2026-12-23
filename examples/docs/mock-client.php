<?php

use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PoliPage\PoliPage;

$mock = new MockClient();
$mock->addResponse(new Response(200, [], '{"documentId":"doc_123"}'));

$factory = new Psr17Factory();
$client = new PoliPage(
    apiKey: 'pp_sandbox_x',
    httpClient: $mock,
    requestFactory: $factory,
    streamFactory: $factory,
);
