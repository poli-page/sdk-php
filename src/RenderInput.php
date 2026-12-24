<?php

declare(strict_types=1);

namespace PoliPage;

/**
 * Render a stored project + template. Used by `render->pdf`,
 * `render->pdfStream`, `render->document`, and `renderToFile`.
 *
 * The render uses the project's copy published in the API key's
 * environment; there is no version to pick. `data` is the template
 * variable map.
 *
 * `idempotencyKey` and `timeout` are SDK-only fields, stripped from
 * `toWire()`.
 */
final readonly class RenderInput
{
    /**
     * @param string               $project        Slug of the project that holds the template.
     * @param string               $template       Slug of the template in that project.
     * @param array<string, mixed> $data           The template's variables.
     * @param PageFormat|null      $format         Page format; not sent when `null`.
     * @param Orientation|null     $orientation    Page orientation; not sent when `null`.
     * @param string|null          $locale         Locale of the render, such as `en-US`; not sent when `null`.
     * @param RenderMetadata|null  $metadata       Your own key/value data, echoed back on the document descriptor.
     * @param string|null          $idempotencyKey `Idempotency-Key` of the call; a new one is generated when `null`.
     * @param float|null           $timeout        Timeout of the call in seconds; the client's when `null`.
     */
    public function __construct(
        public string $project,
        public string $template,
        public array $data,
        public ?PageFormat $format = null,
        public ?Orientation $orientation = null,
        public ?string $locale = null,
        public ?RenderMetadata $metadata = null,
        public ?string $idempotencyKey = null,
        public ?float $timeout = null,
    ) {
    }

    /**
     * Serialise the input to the JSON-encodable array sent to the API:
     * the documented render fields only, `null` optionals omitted.
     *
     * `data` and `metadata` are JSON objects on the wire, so they go out
     * as `\stdClass`: `json_encode` writes a PHP array whose keys run
     * 0..n-1 (the empty array, or keys like "0" that PHP casts to
     * integers) as a JSON array. Values inside `data` are sent as given;
     * pass an object for a nested map that is empty or keyed that way.
     *
     * @return array<string, mixed>
     *
     * @internal Wire shape is an implementation detail; callers should not depend on it.
     */
    public function toWire(): array
    {
        $wire = [
            'project' => $this->project,
            'template' => $this->template,
            'data' => (object) $this->data,
        ];
        if ($this->format !== null) {
            $wire['format'] = $this->format->value;
        }
        if ($this->orientation !== null) {
            $wire['orientation'] = $this->orientation->value;
        }
        if ($this->locale !== null) {
            $wire['locale'] = $this->locale;
        }
        if ($this->metadata !== null) {
            $wire['metadata'] = (object) $this->metadata->toArray();
        }

        return $wire;
    }
}
