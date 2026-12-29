<?php

declare(strict_types=1);

namespace Notify\Exception;

/**
 * 403: the token or account may not do this (`account_inactive`, `api_access_not_enabled`,
 * `insufficient_scope`, `phone_not_verified`, `sender_id_not_allowed`, `forbidden`). For
 * `insufficient_scope`, `details()["required_scopes"]` lists the scopes that would allow the request.
 */
class PermissionException extends ApiException {}
