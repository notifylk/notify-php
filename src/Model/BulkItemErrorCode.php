<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * Why one item of a bulk send failed. New codes may be added; an unknown one
 * comes back as null from the enum accessor (the raw string is still available).
 */
enum BulkItemErrorCode: string
{
    case ValidationFailed = 'validation_failed';
    case InvalidSenderId = 'invalid_sender_id';
    case SenderIdNotAllowed = 'sender_id_not_allowed';
    case UnsupportedDestination = 'unsupported_destination';
    case InsufficientBalance = 'insufficient_balance';
    case NoValidRecipients = 'no_valid_recipients';
    case ServiceUnavailable = 'service_unavailable';
    case ServerError = 'server_error';
}
