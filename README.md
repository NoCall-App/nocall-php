# NoCall PHP SDK

Official PHP client for the [NoCall API](https://nocall.io): phone number lookup, who is calling, spam call and SMS scam checks, for phone numbers from every country.

> **Status: beta.** Install it from this repository; it is not in a package registry yet.

## Install

PHP 8.1 or newer with the curl extension.

```bash
composer config repositories.nocall vcs https://github.com/NoCall-App/nocall-php
composer require nocall/nocall:dev-main
```

## Use

Create an API key in [your NoCall account](https://nocall.io/en/account#api) and set it as `NOCALL_API_KEY` on your server. Never put it in an app, a web page or a repository.

```php
use NoCall\Client;

$nocall = new Client(); // reads NOCALL_API_KEY

$answer = $nocall->whoCalls('+12025550123', 'US');
var_dump($answer->result['risk'], $answer->result['reportCount'], $answer->meta);
```

Every tool of the API works the same way: pass its name and its input.

```php
$nocall->call('sms-check', ['message' => 'Your parcel is held. Pay at https://example.invalid', 'language' => 'en', 'country' => 'GB']);
$nocall->call('link-check', ['url' => 'https://example.com/login', 'country' => 'US']);
$nocall->bulk('phone-risk', [['phone' => '+12025550123'], ['phone' => '+34600111222']]);
$nocall->account(); // credits left, free
```

The [API reference](https://github.com/NoCall-App/nocall-docs/blob/main/docs/api/api.md) lists all the tools, their input and their result. Missing data does not prove that a number is safe.

## Errors

```php
use NoCall\NoCallException;

try {
    $nocall->whoCalls('123');
} catch (NoCallException $error) {
    error_log("$error->status $error->errorCode {$error->getMessage()} $error->requestId");
}
```

## Credits and retries

A lookup costs 1 credit. Invalid input and errors are free.

Network problems, server errors and short waits asked by the API are retried, 2 times at most. Each lookup carries one idempotency key and every retry reuses it, so it is not charged twice. An exhausted quota is never retried.

Change the timeout, the retries or the address with `new Client($apiKey, $baseUrl, $timeout, $maxRetries)`.

## Links

- Guides and API reference: [NoCall-App/nocall-docs](https://github.com/NoCall-App/nocall-docs)
- OpenAPI: [api.nocall.io/v2/openapi.json](https://api.nocall.io/v2/openapi.json)
- Support: [support@nocall.io](mailto:support@nocall.io)

## License

[MIT](LICENSE) © Byteguard Sociedad Limitada
