<?php

namespace AtomExtensions\SharePoint\Services;

/**
 * A failed Microsoft Graph call. getCode() is the HTTP status (0 when the
 * request did not complete), so callers can tell 401/403/404/429 apart.
 */
class GraphRequestException extends \RuntimeException
{
}
