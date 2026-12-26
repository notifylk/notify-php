<?php

declare(strict_types=1);

namespace Notify\Exception;

/**
 * A webhook request failed verification: a signing header is missing or
 * malformed, no signature matches, the timestamp is outside the tolerance,
 * or the verified body is not a webhook payload.
 *
 * Answer such a request with a 4xx (400 or 401) and do not act on its body.
 * The message says what failed; it never contains the secret.
 *
 * It does not extend ApiException: no API call was made.
 */
class WebhookVerificationException extends \RuntimeException {}
