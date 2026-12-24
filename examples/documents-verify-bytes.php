<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PoliPage\PoliPage;

$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);

$path = $argv[1] ?? throw new RuntimeException('usage: documents-verify-bytes.php <file.pdf>');

if (!is_file($path) || !is_readable($path)) {
    throw new RuntimeException("cannot read {$path}");
}

// For a PDF you already hold in memory: it is hashed here; only the hash is sent.
$pdf = (string) file_get_contents($path);
$result = $client->documents->verifyBytes($pdf);

echo count($result->matches) . " document(s) have this PDF\n";
