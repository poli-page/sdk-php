<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PoliPage\PoliPage;

$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);

$identity = $client->auth->whoami();

echo "mode: {$identity->auth->mode}\n";
if ($identity->key !== null) {
    echo "key: {$identity->key->name} ({$identity->key->prefix})\n";
}
if ($identity->org !== null) {
    echo "organization: {$identity->org->name} ({$identity->org->slug})\n";
}
