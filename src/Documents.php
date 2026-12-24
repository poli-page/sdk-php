<?php

declare(strict_types=1);

namespace PoliPage;

use PoliPage\Internal\Constants;
use PoliPage\Internal\Transport;

/**
 * The `documents` namespace exposed as `$client->documents`. Hosts the
 * four stored-document operations per spec v1.3 §6.
 */
final class Documents
{
    /**
     * @internal Construction is owned by {@see PoliPage}.
     */
    public function __construct(private readonly Transport $transport)
    {
    }

    /**
     * Retrieve a stored document's descriptor with a fresh presigned URL.
     * Use this when the URL handed back by `$client->render->document(...)`
     * has expired (15-minute TTL).
     *
     * Spec §6.1. GET /v1/documents/:id.
     *
     * @param string $id The document's id.
     *
     * @throws Exception\AuthenticationException   on 401
     * @throws Exception\PermissionDeniedException on 403
     * @throws Exception\NotFoundException         on 404
     * @throws Exception\GoneException             on 410 DOCUMENT_GONE (document soft-deleted or expired)
     * @throws PoliPageException                   catch-all base
     */
    public function get(string $id): DocumentDescriptor
    {
        $raw = $this->transport->get(self::pathFor($id), null);

        return DocumentDescriptor::fromWire($raw, $this->transport);
    }

    /**
     * Retrieve a stored document's paginated HTML preview. The deployed
     * API responds with `text/html` directly and exposes the page count
     * via the `X-Document-Page-Count` header — the SDK assembles the
     * envelope from both.
     *
     * No counter increments — the engine performs no work.
     *
     * Spec §6.2. GET /v1/documents/:id/preview.
     *
     * @param string $id The document's id.
     *
     * @throws PoliPageException see {@see get} for the failure modes
     */
    public function preview(string $id): DocumentPreviewResult
    {
        $response = $this->transport->getText(
            sprintf(Constants::PATH_DOCUMENT_PREVIEW, rawurlencode($id)),
            null,
        );

        return DocumentPreviewResult::fromText($response);
    }

    /**
     * Generate page thumbnails for a stored document.
     *
     * The deployed API wants the options object nested under a top-level
     * `thumbnails` key (`{"thumbnails": {...options}}`); the SDK wraps
     * and unwraps so callers never see the envelope. Without options (or
     * with none set) the body is `{}` and the API applies its defaults.
     *
     * Spec §6.3. POST /v1/documents/:id/thumbnails.
     *
     * @param string                $id      The document's id.
     * @param ThumbnailOptions|null $options Size, format, quality and pages; the API's defaults when `null`.
     *
     * @return list<Thumbnail>
     *
     * @throws PoliPageException see {@see get} for the failure modes
     */
    public function thumbnails(string $id, ?ThumbnailOptions $options = null): array
    {
        $wire = $options?->toWire() ?? [];
        $response = $this->transport->post(
            sprintf(Constants::PATH_DOCUMENT_THUMBNAILS, rawurlencode($id)),
            $wire === [] ? [] : ['thumbnails' => $wire],
            null,
            null,
        );

        $raw = $response['thumbnails'] ?? null;
        if (!is_array($raw)) {
            throw new PoliPageException(
                'Unexpected thumbnails wire shape: missing or non-array "thumbnails" field',
                PoliPageException::INTERNAL_ERROR,
            );
        }

        $result = [];
        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                throw new PoliPageException(
                    'Unexpected thumbnails wire shape: entry must be an object',
                    PoliPageException::INTERNAL_ERROR,
                );
            }
            $result[] = Thumbnail::fromWire($entry);
        }

        return $result;
    }

    /**
     * Soft-delete a stored document. The PDF is purged from storage;
     * metadata is retained for audit. Idempotent: the API answers `204`
     * for an already-deleted document too, so a re-delete resolves.
     *
     * Spec §6.4. DELETE /v1/documents/:id.
     *
     * @param string $id The document's id.
     *
     * @throws PoliPageException see {@see get} for the failure modes
     */
    public function delete(string $id): void
    {
        $this->transport->delete(self::pathFor($id), null);
    }

    /**
     * Retrieve the proof of a stored document's generation, as the proof
     * payload and the same payload signed by Poli Page as a compact JWS
     * (ES256). Unlike the other documents methods it also answers for a
     * deleted or expired document: `proof->document->state` says which.
     *
     * The SDK does not verify the signature: fetch
     * `GET /.well-known/jwks.json` and use a JOSE library to do so.
     *
     * Spec §7.7. GET /v1/documents/:id/proof.
     *
     * @param string $id The document's id.
     *
     * @throws Exception\NotFoundException on 404 DOCUMENT_NOT_FOUND, or 404 PROOF_NOT_AVAILABLE
     *                                     (the document has no recorded hash)
     * @throws PoliPageException           see {@see get} for the other failure modes;
     *                                     503 PROOF_SIGNING_UNAVAILABLE is retried like any 5xx
     */
    public function proof(string $id): DocumentProofResult
    {
        $raw = $this->transport->get(sprintf(Constants::PATH_DOCUMENT_PROOF, rawurlencode($id)), null);

        return DocumentProofResult::fromWire($raw);
    }

    /**
     * Find the stored documents whose PDF has this SHA-256, among the documents
     * of the key's organization, environment and project scope, newest first.
     * No match is an empty list, never an error.
     *
     * The hash is sent as given: a value that is not 64 lowercase hex
     * characters gets the API's `400 VALIDATION_ERROR`.
     *
     * Spec §7.8. POST /v1/integrity/verify.
     *
     * @param string $sha256 SHA-256 of the PDF, as 64 lowercase hex characters.
     *
     * @throws PoliPageException see {@see get} for the failure modes
     */
    public function verify(string $sha256): VerifyResult
    {
        $raw = $this->transport->post(Constants::PATH_INTEGRITY_VERIFY, ['sha256' => $sha256], null, null);

        return VerifyResult::fromWire($raw);
    }

    /**
     * Hash `$bytes` with SHA-256, here, and call {@see verify}. The PDF is
     * never uploaded.
     *
     * @param string $bytes The bytes of the PDF.
     *
     * @throws PoliPageException see {@see get} for the failure modes
     */
    public function verifyBytes(string $bytes): VerifyResult
    {
        return $this->verify(hash('sha256', $bytes));
    }

    /**
     * Hash the file at `$path` with SHA-256, here, and call {@see verify}.
     * The file is read as a stream in chunks, never whole into memory, and
     * never uploaded.
     *
     * Only a regular file is read. The path's attributes are checked first
     * (following symbolic links), without opening it, so a directory, a
     * FIFO, a socket or a device such as `/dev/stdin` is refused at once
     * instead of blocking on a writer that never comes. To hash a stream,
     * read it and pass the bytes to {@see verifyBytes}.
     *
     * @param string $path Path of the PDF file.
     *
     * @throws PoliPageException with code IO_ERROR (`io_error`) when the file cannot be read:
     *                           missing, not a regular file, unreadable. No status, the message
     *                           `Failed to read file: <path>: <reason>` (`$path` as passed, the
     *                           system's own reason, or `not a regular file`), PHP's error as
     *                           `getPrevious()`. Never retried, and no request is sent
     * @throws PoliPageException see {@see get} for the failure modes of the request
     */
    public function verifyFile(string $path): VerifyResult
    {
        return $this->verify(self::sha256OfFile($path));
    }

    /**
     * @throws PoliPageException with code IO_ERROR
     */
    private static function sha256OfFile(string $path): string
    {
        $handle = null;
        set_error_handler(
            static function (int $severity, string $message): never {
                throw new \ErrorException($message, 0, $severity);
            },
            E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE,
        );
        try {
            // A stream-wrapper path (`https://`, `compress.zlib://`, `php://`...)
            // is not a file on disk: stat() fails on a wrapper without
            // url_stat, and opening it could block or reach the network.
            // Only `file://` is a plain path.
            if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $path) === 1 && stripos($path, 'file://') !== 0) {
                throw self::readError($path, new \RuntimeException('not a regular file'));
            }
            clearstatcache(true, $path);
            try {
                $stat = stat($path);
            } catch (\ErrorException $e) {
                // stat() names no reason: the open that follows does. The path
                // is a plain filesystem path here (wrappers were refused above)
                // and stat() found nothing at it, so the open fails the same way
                // and cannot wait for a writer.
                try {
                    $probe = fopen($path, 'rb');
                    if ($probe !== false) {
                        fclose($probe);
                    }
                } catch (\ErrorException $open) {
                    throw self::readError($path, $open);
                }
                throw self::readError($path, $e);
            }
            if ($stat === false) {
                // Unreachable with the error handler (a failed stat() throws above);
                // it narrows the type for static analysis.
                throw self::readError($path, new \RuntimeException('cannot stat the file'));
            }
            if (($stat['mode'] & 0o170000) !== 0o100000) {
                throw self::readError($path, new \RuntimeException('not a regular file'));
            }

            $handle = fopen($path, 'rb');
            if ($handle === false) {
                throw self::readError($path, new \RuntimeException('cannot open the file'));
            }
            $context = hash_init('sha256');
            do {
                // At most one chunk at a time: a file larger than memory is fine.
                $read = hash_update_stream($context, $handle, Constants::VERIFY_FILE_CHUNK_BYTES);
                $atEnd = feof($handle);
                // No byte and no end: the read failed, do not spin on it.
                if ($read === 0 && !$atEnd) {
                    throw self::readError($path, new \RuntimeException('read failed'));
                }
            } while (!$atEnd);

            return hash_final($context);
        } catch (\ErrorException $e) {
            throw self::readError($path, $e);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            restore_error_handler();
        }
    }

    /**
     * The `io_error` for `$path`. Its reason is the system's text from
     * `$previous`: a PHP warning (`fopen(/a): Failed to open stream:
     * Permission denied`) without the function and its arguments.
     */
    private static function readError(string $path, \Throwable $previous): PoliPageException
    {
        $reason = preg_replace('/^\w+\(.*\): (Failed to open stream: )?/s', '', $previous->getMessage());

        return new PoliPageException(
            str_replace('{reason}', $path . ': ' . ($reason ?? $previous->getMessage()), Constants::MESSAGE_IO_READ_ERROR),
            PoliPageException::IO_ERROR,
            null,
            null,
            $previous,
        );
    }

    private static function pathFor(string $id): string
    {
        return sprintf(Constants::PATH_DOCUMENT, rawurlencode($id));
    }
}
