<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PoliPage\PoliPage;

$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);

$documentId = $argv[1] ?? throw new RuntimeException('usage: documents-proof.php <documentId>');

$result = $client->documents->proof($documentId);

echo "document: {$result->proof->document->id} ({$result->proof->document->state})\n";
echo "pdfSha256: {$result->proof->hashes->pdfSha256}\n";
echo "jws: {$result->jws}\n";
