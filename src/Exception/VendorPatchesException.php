<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Exception;

/**
 * Marker interface implemented by every exception this package throws,
 * so callers can catch-all without enumerating concrete classes.
 */
interface VendorPatchesException extends \Throwable
{
}
