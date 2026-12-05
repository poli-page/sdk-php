<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PoliPage\PoliPage;

$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);

$path = $argv[1] ?? throw new RuntimeException('usage: documents-verify.php <file.pdf>');

// The file is hashed here, in chunks; only the hash is sent.
$result = $client->documents->verifyFile($path);

if ($result->matches === []) {
    echo "no document of this key's scope has this PDF\n";
}

foreach ($result->matches as $match) {
    $template = $match->templateSlug ?? 'unknown template';
    echo "{$match->documentId} ({$template}, {$match->environment}, {$match->state}) rendered {$match->createdAt}\n";
}
