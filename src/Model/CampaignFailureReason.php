<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * Why a `failed` campaign was not sent. New reasons may be added.
 */
enum CampaignFailureReason: string
{
    case InsufficientBalance = 'insufficient_balance';
    case NoValidRecipients = 'no_valid_recipients';
    case SenderIdUnavailable = 'sender_id_unavailable';
    case Unknown = 'unknown';
}
