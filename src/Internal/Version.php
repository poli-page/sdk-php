<?php

declare(strict_types=1);

namespace PoliPage\Internal;

/**
 * Runtime SDK version: on `main`, the next release's, so an install from a
 * commit reports it. Bumped manually (see CONTRIBUTING.md). Exposed as a
 * constant so static analyzers and tests can assert against it without
 * instantiation.
 *
 * @internal
 */
final class Version
{
    public const VERSION = '0.29.0';
}
