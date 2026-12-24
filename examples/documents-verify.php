<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PoliPage\PoliPage;

$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);

$path = $argv[1] ?? throw new RuntimeException('usage: documents-verify.php <file.pdf>');

if (!is_file($path) || !is_readable($path)) {
    throw new RuntimeException("cannot read {$path}");
}

// Only the hash is sent. `verifyFile($path)` and `verifyBytes($pdf)` hash for you.
$result = $client->documents->verify((string) hash_file('sha256', $path));

if ($result->matches === []) {
    echo "no document of this key's scope has this PDF\n";
}

foreach ($result->matches as $match) {
    $template = $match->templateSlug ?? 'unknown template';
    echo "{$match->documentId} ({$template}, {$match->environment}, {$match->state}) rendered {$match->createdAt}\n";
}
