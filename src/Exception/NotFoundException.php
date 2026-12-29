<?php

declare(strict_types=1);

namespace Notify\Exception;

/**
 * 404: the resource does not exist on your account, it is a message or campaign of a sender ID the
 * token may not use, or the path is unknown (`not_found`).
 */
class NotFoundException extends ApiException {}
