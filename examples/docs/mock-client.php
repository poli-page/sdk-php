<?php

use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PoliPage\PoliPage;
use PoliPage\RenderInput;

$mock = new MockClient();
$mock->addResponse(new Response(200, [], json_encode([
    'documentId' => 'doc_123',
    'organizationId' => 'org_123',
    'environment' => 'sandbox',
    'format' => 'A4',
    'pageCount' => 1,
    'sizeBytes' => 1024,
    'createdAt' => '2026-05-21T12:00:00Z',
    'presignedPdfUrl' => 'https://storage.example/doc_123.pdf',
    'expiresAt' => '2026-05-21T12:15:00Z',
], JSON_THROW_ON_ERROR)));

$factory = new Psr17Factory();
$client = new PoliPage(
    apiKey: 'pp_sandbox_x',
    httpClient: $mock,
    requestFactory: $factory,
    streamFactory: $factory,
);

$doc = $client->render->document(new RenderInput(project: 'billing', template: 'invoice', data: []));
echo "{$doc->documentId}: {$doc->pageCount} page\n";
