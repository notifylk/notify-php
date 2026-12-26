<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * The result of a delete: the API answers `204 No Content`, so there is no
 * object to return, only the id that was deleted and the request id.
 */
final class Deleted
{
    /**
     * @internal returned by the delete operations
     */
    public function __construct(
        private readonly string $id,
        private readonly ?string $requestId,
    ) {}

    /**
     * The id of the deleted resource.
     */
    public function id(): string
    {
        return $this->id;
    }

    /**
     * The `X-Request-Id` of the delete response.
     */
    public function requestId(): ?string
    {
        return $this->requestId;
    }
}
