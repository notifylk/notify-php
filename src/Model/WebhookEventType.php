<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * The webhook event types the SDK knows. More may be added to the API (see
 * "Compatibility" in the API reference): WebhookEvent::typeEnum() returns null
 * for a type that is not listed here, and WebhookEvent::type() still returns
 * its string.
 */
enum WebhookEventType: string
{
    case MessageDelivered = 'message.delivered';
    case MessageUndelivered = 'message.undelivered';
    case MessageFailed = 'message.failed';
    case BalanceLow = 'balance.low';
    case WebhookTest = 'webhook.test';
}
