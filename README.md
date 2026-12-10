# Notify.lk PHP SDK

**Version 2.0, for the Notify.lk API v2, is in progress on this branch.** It is not released yet, and its API may still change.

Looking for the v1 client? It lives on the [`1.x`](https://github.com/notifylk/notify-php/tree/1.x) branch.

## Requirements

PHP 8.1 or later. The SDK uses the PSR-18 HTTP client your application already has (Guzzle, Symfony HttpClient and others), found with `php-http/discovery`, and falls back to a built-in cURL client when there is none.

## Development

```sh
composer install
composer test   # PHPUnit
composer stan   # PHPStan
composer cs     # code style (PER-CS)
```

## License

Apache 2.0. See [LICENSE](LICENSE).
