<?php

declare(strict_types=1);

namespace Notify\Exception;

/**
 * 5xx: an error on our side (`server_error`, `service_unavailable`, or any other 5xx).
 * The SDK has already retried it where that is safe.
 */
class ServerException extends ApiException {}
