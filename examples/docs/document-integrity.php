<?php

// The proof of a document's generation, and the same payload signed by Poli Page.
$result = $client->documents->proof($doc->documentId);
// $result->proof->hashes->pdfSha256, $result->proof->document->state, ..., $result->jws

// Which stored documents have this PDF? Hashed here; the PDF is never uploaded.
$verified = $client->documents->verifyFile('invoice.pdf');   // or verifyBytes($pdfBytes), verify($sha256)
foreach ($verified->matches as $match) {
    echo $match->documentId, ' ', $match->state, "\n";
}
