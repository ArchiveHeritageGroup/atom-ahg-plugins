<?php

namespace AhgPortableExportPlugin\Services\Release;

/** A release step was refused; $failures says why, in words an archivist can act on (catalogue#322). */
class ReleaseException extends \RuntimeException
{
    /** @var string[] */
    public $failures = [];

    /** @param string[] $failures */
    public function __construct(string $message, array $failures = [])
    {
        parent::__construct($message);
        $this->failures = $failures;
    }
}
