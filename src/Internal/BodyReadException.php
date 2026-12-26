<?php

declare(strict_types=1);

namespace Notify\Internal;

/**
 * The response body could not be read completely (a timeout or a dropped
 * connection while streaming it). Handled like a network error.
 *
 * @internal
 */
final class BodyReadException extends \RuntimeException {}
