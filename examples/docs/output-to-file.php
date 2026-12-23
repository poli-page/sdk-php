<?php

use PoliPage\RenderInput;

use function PoliPage\renderToFile;

renderToFile(
    $client,
    new RenderInput(project: 'billing', template: 'invoice', data: []),
    './out.pdf',
);
