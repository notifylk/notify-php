<?php

declare(strict_types=1);

namespace Notify\Tests\Support;

/**
 * A stream that returns part of a body, then fails the way Symfony's lazy
 * response stream does on a timeout: with a warning.
 */
final class FailingStreamWrapper
{
    public const PROTOCOL = 'notify-failing';

    /** @var resource|null */
    public $context;

    private bool $sentPart = false;

    public static function register(): void
    {
        if (!\in_array(self::PROTOCOL, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::PROTOCOL, self::class);
        }
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_read(int $count): string|false
    {
        if (!$this->sentPart) {
            $this->sentPart = true;

            return '{"data":';
        }

        trigger_error('Idle timeout reached for "https://api.notify.lk/v2/account".', \E_USER_WARNING);

        return false;
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        return false;
    }

    public function stream_tell(): int
    {
        return 0;
    }

    public function stream_eof(): bool
    {
        return false;
    }

    /**
     * @return array<int|string, int>
     */
    public function stream_stat(): array
    {
        return [];
    }
}
