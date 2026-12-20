<?php

declare(strict_types=1);

namespace PoliPage;

use PoliPage\Internal\Constants;
use PoliPage\Internal\Http\TextResponse;

/**
 * Result of `$client->documents->preview($id)` and of
 * `$client->render->preview($input)`. The deployed API responds with
 * `text/html` directly (not a JSON envelope), exposing the page count via
 * the `X-Document-Page-Count` response header.
 *
 * The field is `pageCount` (singular), as on the stored document.
 */
final readonly class DocumentPreviewResult
{
    public function __construct(
        public string $html,
        public int $pageCount,
    ) {
    }

    /**
     * @internal Wire-parsing entry point; called by the Documents and Render namespaces.
     *
     * A missing, non-numeric or negative `X-Document-Page-Count` is 0.
     */
    public static function fromText(TextResponse $response): self
    {
        $header = $response->header(Constants::HEADER_DOCUMENT_PAGE_COUNT);
        $pageCount = $header !== null && is_numeric($header) ? max(0, (int) $header) : 0;

        return new self(html: $response->body, pageCount: $pageCount);
    }
}
