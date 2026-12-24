<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PoliPage\PoliPage;

$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);

$path = $argv[1] ?? throw new RuntimeException('usage: documents-verify-file.php <file.pdf>');

// The file is hashed here, in chunks; only the hash is sent.
$result = $client->documents->verifyFile($path);

echo count($result->matches) . " document(s) have this PDF\n";
