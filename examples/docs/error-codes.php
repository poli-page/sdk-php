<?php

use PoliPage\PoliPageException;
use PoliPage\RenderInput;

try {
    $doc = $client->render->document(new RenderInput(
        project: 'billing',
        template: 'invoice',
        data: ['invoiceNumber' => 'INV-001'],
    ));
} catch (PoliPageException $e) {
    if ($e->errorCode === PoliPageException::ORGANIZATION_PAYMENT_GRACE) {
        return showBanner('Subscription has unpaid invoices.');
    }
    if ($e->errorCode === PoliPageException::ORGANIZATION_CANCELLED) {
        return showBanner('Subscription cancelled — service is read-only.');
    }
    if ($e->errorCode === PoliPageException::DOCUMENT_NOT_FOUND) {
        return show404();
    }
    if ($e->errorCode === PoliPageException::DOCUMENT_GONE) {
        return show410();    // deleted, or a sandbox document past its 30 days
    }
    throw $e;
}
