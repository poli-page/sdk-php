<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * Something a render did silently, listed in `DocumentDescriptor::$diagnostics`.
 * Spec §7.1.
 *
 * `kind` is `clipped`, `missing-asset`, `dropped-font`, `missing-character`,
 * `ignored-attribute` or `ignored-style` today, an open set returned as the API
 * sent it. `elementId` is sent for `clipped`, `path` for `missing-asset` and
 * `dropped-font`; each is `null` when not sent.
 */
final readonly class Diagnostic
{
    public function __construct(
        public string $kind,
        public string $message,
        public ?string $elementId,
        public ?string $path,
    ) {
    }

    /**
     * @internal Wire-parsing entry point; called by {@see DocumentDescriptor}.
     *
     * @param array<array-key, mixed> $raw
     *
     * @throws PoliPageException with code INTERNAL_ERROR on shape violations
     */
    public static function fromWire(array $raw): self
    {
        $kind = $raw['kind'] ?? null;
        $message = $raw['message'] ?? null;
        $elementId = $raw['elementId'] ?? null;
        $path = $raw['path'] ?? null;

        if (!is_string($kind) || !is_string($message)
            || ($elementId !== null && !is_string($elementId))
            || ($path !== null && !is_string($path))
        ) {
            throw new PoliPageException(
                'Unexpected diagnostic wire shape: expected {kind: string, message: string, elementId: string|null, path: string|null}',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        return new self(
            kind: $kind,
            message: $message,
            elementId: $elementId,
            path: $path,
        );
    }
}
