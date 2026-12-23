<?php

use PoliPage\RenderInput;

$doc = $client->render->document(new RenderInput(
    project: 'billing',
    template: 'invoice',
    data: ['invoiceNumber' => 'INV-001'],
));

if ($doc->storage === 'ephemeral') {
    file_put_contents('./out.pdf', $doc->downloadPdf()); // gone after $doc->deleteAfter
}
