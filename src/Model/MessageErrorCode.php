<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * Why a message failed. New codes may be added; treat an unknown code like
 * `provider_rejected`.
 */
enum MessageErrorCode: string
{
    case InvalidDestination = 'invalid_destination';
    case SenderRejected = 'sender_rejected';
    case InvalidContent = 'invalid_content';
    case Throttled = 'throttled';
    case ProviderError = 'provider_error';
    case ProviderRejected = 'provider_rejected';
    case Undeliverable = 'undeliverable';
    case Expired = 'expired';
    case Unknown = 'unknown';
}
