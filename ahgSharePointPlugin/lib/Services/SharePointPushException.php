<?php

namespace AtomExtensions\SharePoint\Services;

/**
 * A push API refusal with an HTTP status, a stable error code for the client
 * and a message safe to show the user. Internal detail never goes in here;
 * log it separately.
 */
class SharePointPushException extends \RuntimeException
{
    public function __construct(
        private int $httpStatus,
        private string $errorCode,
        string $userMessage,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($userMessage, 0, $previous);
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
