<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * What `$client->documents->verify(...)`, `verifyBytes(...)` and
 * `verifyFile(...)` return: the documents of the key's organization,
 * environment and project scope whose PDF has the hash, newest first. No
 * match is an empty list, never an error. Spec §7.8.
 */
final readonly class VerifyResult
{
    /**
     * @param list<IntegrityMatch> $matches
     */
    public function __construct(
        public array $matches,
    ) {
    }

    /**
     * @internal Wire-parsing entry point; called by the Documents namespace.
     *
     * @param array<array-key, mixed> $raw
     *
     * @throws PoliPageException with code INTERNAL_ERROR on shape violations
     */
    public static function fromWire(array $raw): self
    {
        $entries = $raw['matches'] ?? null;
        if (!is_array($entries)) {
            throw new PoliPageException(
                'Unexpected verify wire shape: missing or non-array "matches" field',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        $matches = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                throw new PoliPageException(
                    'Unexpected verify wire shape: a match must be an object',
                    PoliPageException::INTERNAL_ERROR,
                );
            }
            $matches[] = IntegrityMatch::fromWire($entry);
        }

        return new self($matches);
    }
}
