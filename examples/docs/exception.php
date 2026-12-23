<?php

use PoliPage\PoliPageException;
use PoliPage\RenderInput;

try {
    $client->render->pdf(new RenderInput(
        project: 'billing',
        template: 'invoice',
        data: ['invoiceNumber' => 'INV-001'],
    ));
} catch (PoliPageException $e) {
    error_log(sprintf('%s %s — %s', $e->errorCode, $e->requestId ?? '', $e->getMessage()));
    throw $e;
}
