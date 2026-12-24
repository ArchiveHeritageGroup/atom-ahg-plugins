<?php

namespace AhgRicLens\Lens;

/**
 * A lens refused or failed, with the stable code of OpenRiC CDKR Document 02,
 * section 10. The message is safe to show: it never names a protected entity
 * or the query behind it.
 */
class LensError extends \RuntimeException
{
    public const INVALID = 'INVALID_DEFINITION';
    public const UNSUPPORTED = 'UNSUPPORTED_CAPABILITY';
    public const NOT_AVAILABLE = 'NOT_AVAILABLE';
    public const CONFLICT = 'REVISION_CONFLICT';
    public const POLICY_CHANGED = 'POLICY_CHANGED';
    public const FORBIDDEN = 'NOT_AVAILABLE';

    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    /** The HTTP status a page answers with. */
    public function httpStatus(): int
    {
        return match ($this->errorCode) {
            self::INVALID => 400,
            self::UNSUPPORTED => 422,
            self::CONFLICT, self::POLICY_CHANGED => 409,
            default => 404,
        };
    }
}
