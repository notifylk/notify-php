# Notify.lk PHP SDK

The official PHP SDK for the [Notify.lk](https://www.notify.lk) API v2: send SMS, track delivery, manage contacts and groups, and verify webhooks.

> **Beta.** API v2 and this SDK (2.0) are in beta, and 2.0 is released as `2.0.0-beta.*` until the API leaves beta. The API's compatibility promise (additive changes only) applies during the beta, and the SDK is built so that new fields, enum values and event types never break your code.

Looking for the v1 client? It lives on the [`1.x`](https://github.com/notifylk/notify-php/tree/1.x) branch and keeps working with API v1.

- [Requirements](#requirements)
- [Installation](#installation)
- [Creating a client](#creating-a-client)
- [Sending messages](#sending-messages)
- [Contacts and groups](#contacts-and-groups)
- [Reading and listing](#reading-and-listing)
- [Errors](#errors)
- [Retries and idempotency](#retries-and-idempotency)
- [Webhooks](#webhooks)
- [Development](#development)

## Requirements

- PHP 8.1 or later.
- An HTTP client. The SDK uses the [PSR-18](https://www.php-fig.org/psr/psr-18/) client your application already has (Guzzle, Symfony HttpClient and others), found with [`php-http/discovery`](https://github.com/php-http/discovery), and has no hard dependency on any HTTP client. When none is installed, it falls back to a small built-in client that needs the `curl` extension.

## Installation

```sh
composer require notifylk/notify-php:^2.0@beta
```

The `@beta` flag is needed while 2.0 is in beta, unless your project's `minimum-stability` already allows beta releases.

Composer may ask whether to trust the `php-http/discovery` plugin. Either answer works: the SDK brings its own PSR-7/PSR-17 implementation (`nyholm/psr7`).

## Creating a client

Create an API v2 token in the dashboard under Settings → API Keys, and keep it out of your code:

```php
$notify = new Notify\Client(getenv('NOTIFY_API_TOKEN'));
```

Options go in the second argument:

```php
$notify = new Notify\Client(getenv('NOTIFY_API_TOKEN'), [
    'timeout' => 15,         // seconds per attempt (default 30)
    'connect_timeout' => 5,  // seconds to connect (default 10)
    'max_retries' => 3,      // retries after the first attempt (default 2; 0 turns retries off)
]);
```

| Option | Default | |
| --- | --- | --- |
| `base_url` | `https://api.notify.lk/v2` | The API base URL. |
| `timeout` | `30` | Seconds allowed for each attempt of a request. |
| `connect_timeout` | `10` | Seconds allowed to connect. |
| `max_retries` | `2` | Retries for failures that are safe to retry (see [Retries](#retries-and-idempotency)). |
| `http_client` | discovered | A PSR-18 client to use instead of the discovered one. |
| `request_factory`, `stream_factory`, `response_factory` | discovered | PSR-17 factories. |

With a discovered Guzzle 7 or Symfony HttpClient (6.2+), the SDK applies `timeout` and `connect_timeout` and keeps the client's other settings (proxy, CA bundle, middleware). With your own `http_client`, set the timeouts on that client: PSR-18 gives the SDK no way to change them, so passing `timeout` or `connect_timeout` together with `http_client` throws.

```php
$notify = new Notify\Client(getenv('NOTIFY_API_TOKEN'), [
    'http_client' => new GuzzleHttp\Client(['timeout' => 15, 'proxy' => 'http://proxy.internal:3128']),
]);
```

An empty token, an unknown option or an invalid value throws `InvalidArgumentException`.

## Sending messages

Phone numbers are E.164 (`+94771234567`). `from` is a sender ID approved on your account.

```php
$result = $notify->messages->send([
    'from' => 'MyBrand',
    'to' => '+94771234567',
    'body' => 'Your order #1234 has shipped.',
    'client_ref' => 'order-1234', // optional: your own reference, filterable in lists
]);

$campaign = $result->campaign(); // one send request makes one campaign
foreach ($result->messages() as $message) { // and one message per recipient
    echo $message->id(), ' ', $message->to(), ' ', $message->status(), "\n";
}
```

`to` also takes a list of up to 1,000 numbers. A number listed twice gets one message.

The encoding is detected from the body: Sinhala, Tamil and other text that GSM cannot carry is sent and billed as unicode. Pass `unicode` to choose it yourself. Only the body is looked at, so if your contacts' names (`[fname]`, `[lname]`) are in Sinhala or Tamil and the body is not, pass `'unicode' => true`, or the names arrive as `?`.

### Bulk send

One request with up to 100 items, each with its own body and recipients (at most 1,000 recipients in total). Each item becomes its own campaign, and is accepted or fails on its own:

```php
$result = $notify->messages->sendBulk([
    'messages' => [
        ['from' => 'MyBrand', 'to' => '+94771234567', 'body' => 'Hi Kasun, your table is ready.'],
        ['from' => 'MyBrand', 'to' => ['+94712345678', '+94713456789'], 'body' => 'ඔබේ ඇණවුම සූදානම්.'],
    ],
]);

foreach ($result->accepted() as $item) {
    echo "Item {$item->index()}: campaign {$item->campaign()?->id()}\n";
}
foreach ($result->failed() as $item) {
    echo "Item {$item->index()} failed: {$item->error()?->code()}\n";
}
```

`results()` returns every item in request order; `isAccepted()` and `isFailed()` tell them apart. The response is `200` even when items fail. Fix a failed item and send it in a new request with a new idempotency key: resending the same request with the same key only replays these results. An item that failed with `server_error` may or may not have been sent, so check `messages->list(['client_ref' => ...])` before resending it.

### Scheduled send

Pass `scheduled_at`, an ISO 8601 date-time in the future with an explicit offset. The API answers with the campaign and no messages yet: they are created (and billed) when the schedule fires. `scheduled_at` works on `sendBulk` too, for every item.

```php
$result = $notify->messages->send([
    'from' => 'MyBrand',
    'to' => '+94771234567',
    'body' => 'Reminder: your appointment is tomorrow at 10:00.',
    'scheduled_at' => '2026-07-10T15:00:00+05:30',
]);

// Changed your mind? Cancel the campaign before it starts.
$notify->campaigns->cancel($result->campaign()?->id());
```

## Contacts and groups

Sending adds new recipients to your contacts unless you pass `'save_contacts' => false`. To also add every recipient to one of your groups, pass the group's id as `save_to_group_id`, on a send or on each item of a bulk send:

```php
$notify->messages->send([
    'from' => 'MyBrand',
    'to' => ['+94771234567', '+94712345678'],
    'body' => 'Thanks for joining!',
    'save_to_group_id' => 'grp_01JDQ3X7KD8M2N5P6R0T4VWXYZ',
]);
```

Only the numbers in `to` get the message: it is not sent to the group's other members. `save_to_group_id` cannot be combined with `'save_contacts' => false`.

You can also manage contacts and groups directly:

```php
$group = $notify->groups->create(['name' => 'Customers']);

$contact = $notify->contacts->create([
    'phone_number' => '+94771234567',
    'first_name' => 'Nimal',
    'group_id' => $group->id(),
]);
$contact->wasCreated(); // true for a new contact, false when the contact with this number was updated or restored
```

`contacts` and `groups` also have `list()`, `get()`, `update()` (changes only the fields you pass; pass `null` to clear one) and `delete()`.

## Reading and listing

```php
$message = $notify->messages->get('msg_01JDQ3X7KB3M8T4ZP6R0N5EWAC');

$account = $notify->account->get();
echo $account->balance()?->amount(); // a string such as "1250.50": amounts are never floats
```

List operations are cursor-paginated and return one page:

```php
$page = $notify->messages->list(['status' => 'delivered', 'per_page' => 50]);

foreach ($page->items() as $message) {
    // ...
}

$page->hasMore();    // whether another page follows
$page->nextCursor(); // pass it back as 'cursor' to continue later
$page->nextPage();   // the next page, or null on the last one
```

`autoPaginate()` walks every item of every page, fetching each page only when it is needed:

```php
foreach ($notify->messages->list(['client_ref' => 'order-1234'])->autoPaginate() as $message) {
    echo $message->id(), ' ', $message->status(), "\n";
}
```

Response objects are read-only. Their accessors return `null` instead of throwing when a field is missing or holds a value the SDK does not know yet (a new message status, for example). `toArray()` returns the raw data, including fields the SDK does not know, and `requestId()` the response's `X-Request-Id`.

## Errors

Every API error is a `Notify\Exception\ApiException`, or one of its subclasses by family:

| Exception | When |
| --- | --- |
| `AuthenticationException` | `401`: the token is missing, wrong, revoked or expired. |
| `PermissionException` | `403`: the account is inactive, its phone number is not verified, API access is not enabled, the token lacks a scope, or it may not use the sender ID. |
| `NotFoundException` | `404`: no such resource on your account, or a message or campaign of a sender ID the token may not use. |
| `ValidationException` | `422`: the request is invalid, or has a field or filter the API does not know. `fields()` has the errors per field. |
| `InsufficientBalanceException` | `402`: not enough credit. Nothing was sent or billed. |
| `RateLimitException` | `429`, after the retries. `retryAfter()` is the number of seconds to wait. |
| `IdempotencyException` | An `Idempotency-Key` problem, such as one key reused for a different request. |
| `ServerException` | `5xx`. |
| `ApiConnectionException` | No response: a network error, a DNS or TLS failure, or a timeout. `status()` is `null`. |

Each has `code()` (the API's machine-readable error code, such as `validation_failed`), `status()`, `getMessage()`, `details()`, `requestId()` and, for sends, `idempotencyKey()`. Branch on the class or on `code()`, never on the message. New error codes may be added; an unknown code maps to a class by its HTTP status, so catching a family keeps working.

```php
use Notify\Exception;

try {
    $result = $notify->messages->send($request);
} catch (Exception\ValidationException $e) {
    // Fix the request: $e->fields() is ['to' => ['...'], ...]
} catch (Exception\InsufficientBalanceException $e) {
    // Top up. Nothing was sent.
} catch (Exception\ApiConnectionException $e) {
    // No response: the outcome is unknown. Resend later with the same key; it is never sent twice.
    queueResend($request, $e->idempotencyKey());
} catch (Exception\ServerException $e) {
    // See "Retries and idempotency" below: a 503 can be resent with the same key, a 500 cannot.
} catch (Exception\ApiException $e) {
    error_log("Notify.lk error {$e->code()} (request {$e->requestId()}): {$e->getMessage()}");
}
```

Quote `requestId()` when you contact support: it identifies the request in our logs.

## Retries and idempotency

The SDK retries the failures that are safe to retry, up to `max_retries` times (default 2), with exponential backoff and jitter. When the API sends `Retry-After`, the SDK waits that long instead; if it asks for more than 60 seconds, the SDK throws straight away (for example a `RateLimitException` with `retryAfter()`) rather than block.

| Failure | Reads (`GET`) | Sends | Other writes |
| --- | --- | --- | --- |
| Network error or timeout | retried | retried, same key | retried |
| `429`, `503` | retried | retried, same key | retried |
| `409 idempotency_key_in_progress` | | retried, same key | |
| Other `5xx` | retried | not retried | not retried |
| Other `4xx` | not retried | not retried | not retried |

**Sends are idempotent.** `send` and `sendBulk` carry an `Idempotency-Key`: a new UUID v4 for each call, reused on every retry of that call. A retry with the same key and the same request never sends or bills again: the API returns the original response (same status, body and `X-Request-Id`) with `isReplayed()` true, or a `403` if the token may no longer use its sender ID. Keys are scoped to your account and kept for 24 hours. Reusing a key for a different request is rejected (`IdempotencyException`, code `idempotency_key_reused`): a new request needs a new key.

When a send still fails after the SDK's retries, the exception's `idempotencyKey()` is the key it used. What to do next depends on the failure:

| Failure | Was anything sent? | What to do |
| --- | --- | --- |
| `ApiConnectionException` (no response) | Unknown | Resend the same request with the **same key**, now or later from a queue. It either returns the original result or sends once. |
| `ServerException` with status `503` | No | Resend with the **same key** after `retryAfter()` seconds. |
| `PermissionException`, code `sender_id_not_allowed`, when resending with an earlier key | Not by this attempt, but the earlier one may have been | Resend with the **same key** and a token that may use the sender ID, or check `messages->list(['client_ref' => ...])` with such a token. **Do not** switch to a new key before you know. |
| `RateLimitException`, `InsufficientBalanceException`, other `4xx` | No | Fix the cause, then resend; the same key works. |
| `IdempotencyException`, code `idempotency_key_in_progress` | The first attempt is still running | Wait and resend with the same key (the SDK already retried it). |
| `IdempotencyException`, code `idempotency_key_interrupted` | Partly: `details()['campaign_ids']` lists the campaigns it created | Check those campaigns and send anything missing with a **new key**. When `campaign_ids` is absent, check `messages->list(['client_ref' => ...])`. |
| `ServerException` with status `500` (or another `5xx`) | Unknown | **Do not** resend with the same key: the API replays the same `500` for the key's 24 hours. Check `messages->list(['client_ref' => ...])` and send whatever is missing with a **new key**. |

```php
use Notify\Exception;

try {
    $result = $notify->messages->send($request, ['idempotency_key' => $savedKey]);
    $result->isReplayed(); // true when the API returned the result of the earlier attempt
} catch (Exception\ServerException $e) {
    if ($e->status() === 503) {
        // Nothing was sent: resend later with the same $savedKey.
    } else {
        // Unknown outcome, and the key is spent: reconcile by client_ref, then resend what is missing with a new key.
        $sent = iterator_to_array($notify->messages->list(['client_ref' => $request['client_ref']])->autoPaginate());
    }
}
```

Set a `client_ref` on every send you may need to reconcile: it is the filter to find what a send created. To make a send idempotent across your own retries from the start (a queued job that may run twice, for example), pass a key of your own, derived from your data, such as `"order-1234-shipped"`.

## Webhooks

Instead of polling, Notify.lk can POST events to your server: delivery reports (`message.delivered`, `message.undelivered`, `message.failed`), `balance.low` and `webhook.test`. Register an HTTPS URL in the dashboard under Settings → Webhooks, choose the event types, and copy the endpoint's signing secret (`whsec_...`).

`Notify\Webhook::verify()` checks the request's signature and timestamp, and returns its events. It throws `Notify\Exception\WebhookVerificationException` when the request is not genuine: answer it with a `400` and ignore it.

**Pass the raw body**, exactly as received. Never decode the JSON and encode it again: that changes the bytes, and the signature no longer matches.

### Plain PHP

```php
use Notify\Exception\WebhookVerificationException;
use Notify\Webhook;

$body = file_get_contents('php://input');

try {
    $events = Webhook::verify($body, $_SERVER, getenv('NOTIFY_WEBHOOK_SECRET'));
} catch (WebhookVerificationException $e) {
    http_response_code(400);
    exit;
}

foreach ($events as $event) {
    if (alreadyProcessed($event->id())) { // deduplicate on the event id
        continue;
    }

    match ($event->type()) {
        'message.delivered', 'message.undelivered', 'message.failed' => updateMessage($event->message()),
        'balance.low' => alertLowBalance($event->data()['balance']['amount']),
        default => null, // webhook.test, and types added later: acknowledge and ignore
    };

    markProcessed($event->id());
}

http_response_code(204);
```

The headers can be `$_SERVER`, `getallheaders()`, a flat array (`['webhook-id' => '...']`) or a PSR-7 or Symfony style array of lists (`['Webhook-Id' => ['...']]`). Header names are case-insensitive.

### Laravel

Read the body with `$request->getContent()`, and turn CSRF protection off for the route (Laravel 11 and later shown):

```php
use Illuminate\Http\Request;
use Notify\Exception\WebhookVerificationException;
use Notify\Webhook;

Route::post('/webhooks/notify', function (Request $request) {
    try {
        $events = Webhook::verify(
            $request->getContent(),
            $request->headers->all(),
            config('services.notify.webhook_secret'),
        );
    } catch (WebhookVerificationException $e) {
        abort(400);
    }

    foreach ($events as $event) {
        ProcessNotifyEvent::dispatch($event->toArray()); // do the slow work in a queued job
    }

    return response()->noContent();
})->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
```

Instead of `withoutMiddleware()`, you can exclude the path in `bootstrap/app.php` with `$middleware->validateCsrfTokens(except: ['webhooks/notify'])`. Or put the route in `routes/api.php` (after `php artisan install:api`), which has no CSRF protection; its URL then starts with `/api`.

### PSR-7

With a PSR-7 request (Slim, Mezzio, a PSR-15 middleware and others):

```php
$events = Notify\Webhook::verifyRequest($request, $secret);
```

### Batches and duplicates

- **Every request is a batch** of 1 to 100 events, possibly of different types, and `verify()` returns all of them. Answer with any `2xx` within 10 seconds to acknowledge every event in the request, and do slow work after responding.
- **Deduplicate on `events[].id`** (`$event->id()`), **not on the `webhook-id` header.** Delivery is at least once, in any order. A retry is a new request with a new `webhook-id`, and may group events differently, so one event can arrive in two requests with different `webhook-id`s. Here Notify.lk differs from the Standard Webhooks specification, where `webhook-id` identifies the event.
- **Unknown event types** are returned like the others, with `type()` set and `typeEnum()` `null`. Acknowledge and ignore them: new types may be added.

### What `verify()` checks

Requests are signed as the [Standard Webhooks](https://www.standardwebhooks.com) specification describes:

- The signature is the base64 HMAC-SHA256 of `{webhook-id}.{webhook-timestamp}.{raw body}`, keyed with the base64-decoded part of the secret after `whsec_` (padded or not).
- Every space-separated `v1,` entry of `webhook-signature` is checked with a constant-time comparison, and any match is accepted, so verification keeps working while a secret is rotated.
- `webhook-timestamp` must be an integer within 5 minutes of your clock, in either direction, which stops replays. Keep your server's clock in sync (NTP). The fourth argument changes the window, in seconds: `Webhook::verify($body, $headers, $secret, 600)`.

In your own tests, verify a recorded request by passing the time it was signed: `Webhook::verify($body, $headers, $secret, now: 1796465730)`.

A secret that is empty, or not `whsec_` followed by base64, is a setup mistake rather than a bad request: it throws `InvalidArgumentException`.

The events are `Notify\Model\WebhookEvent` objects with `id()`, `type()`, `typeEnum()` (a `Notify\Model\WebhookEventType`, or `null` for a type the SDK does not know), `createdAt()`, `data()` (the event's `data` as an array) and `toArray()`. For `message.*` events, `message()` returns that data as a `Notify\Model\Message`, the same object `$notify->messages->get()` returns, and its `status()` always matches the event type; for other events it returns `null`.

## Development

```sh
composer install
composer test   # PHPUnit: unit and integration tests, no network
composer stan   # PHPStan, level max
composer cs     # code style (PER-CS); composer cs:fix fixes it
```

### Smoke test against a real API

`tests/Smoke` calls a real API with a real token. It is excluded from `composer test` and never runs in CI. Run it by hand, against a test environment and a test account:

```sh
NOTIFY_API_TOKEN=nlk_... NOTIFY_BASE_URL=https://api.example.test/v2 composer smoke
```

It is read-only (it reads the account, pages through messages and checks the error mapping) unless you also set `NOTIFY_SMOKE_TO` (a phone number) and `NOTIFY_SMOKE_FROM` (an approved sender ID): then it sends one message, which costs credit, and checks that resending it with the same idempotency key is a replay. Without `NOTIFY_API_TOKEN` and `NOTIFY_BASE_URL`, every smoke test is skipped.

## License

Apache 2.0. See [LICENSE](LICENSE).
