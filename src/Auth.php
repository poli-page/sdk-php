<?php

declare(strict_types=1);

namespace PoliPage;

use PoliPage\Internal\Constants;
use PoliPage\Internal\Transport;

/**
 * The `auth` namespace exposed as `$client->auth`.
 */
final class Auth
{
    /**
     * @internal Construction is owned by {@see PoliPage}.
     */
    public function __construct(private readonly Transport $transport)
    {
    }

    /**
     * Who the client's API key is: its authentication, the key itself and its
     * organization. `GET /v1/me`; the answer's `user` (always `null` for an
     * API key) is not part of the result.
     *
     * @throws Exception\AuthenticationException on 401
     * @throws PoliPageException                 see {@see Documents::get} for the other failure modes
     */
    public function whoami(): Identity
    {
        return Identity::fromWire($this->transport->get(Constants::PATH_ME, null));
    }
}
