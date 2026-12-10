<?php

declare(strict_types=1);

namespace Notify\Exception;

/**
 * No response was received: a network error, a DNS or TLS failure, or a timeout.
 *
 * status(), code() and requestId() are null. The original PSR-18 exception is
 * available through getPrevious(). For a send, idempotencyKey() is the key it
 * used: sending the same request again with that key is safe, because the API
 * never sends or bills twice for one key.
 */
class ApiConnectionException extends ApiException {}
