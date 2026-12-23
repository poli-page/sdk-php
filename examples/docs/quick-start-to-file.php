<?php

require __DIR__ . '/../../vendor/autoload.php';

use PoliPage\PoliPage;
use PoliPage\RenderInput;

use function PoliPage\renderToFile;

$client = PoliPage::client($_ENV['POLI_PAGE_API_KEY']);
renderToFile(
    $client,
    new RenderInput(
        project: 'getting-started',
        template: 'welcome',
        data: ['name' => 'SDK Demo'],
    ),
    './welcome.pdf',
);
