<?php

declare(strict_types=1);

namespace Notify\Exception;

/**
 * 401: the token is missing, invalid, expired or revoked (`unauthenticated`).
 */
class AuthenticationException extends ApiException {}
