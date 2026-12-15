---
description: >
  Explore Castor's `wait_for` functions to handle various scenarios like waiting
  for ports, URLs, HTTP responses, and Docker containers or custom scenarios.
---

# Waiting for things

`wait_for` and `wait_for_*` functions are designed to help developers handle
various case where waiting is necessary (e.g. waiting for a condition to be
satisfied, for a port to be accessible, etc.).

## Common parameters

The following parameters are common to most of the functions:

- `$timeout` (int): Timeout duration in seconds. Default is 10 seconds.
- `$quiet` (bool): Whether to suppress output. Default is false.
- `$intervalMs` (int): Interval between checks in milliseconds. Default is 100.
- `$message` (?string): Custom message to display before waiting. Default is null.

## How to handle when the condition is met or when timeout is reached

The `wait_for` and `wait_for_*` functions throw a `WaitForTimeoutException`
exception when the timeout is reached. You can catch this exception and handle
it accordingly.

Example:

```php
try {
    wait_for(...); // wait_for_port, wait_for_url, wait_for_http_status, etc.
} catch (WaitForTimeoutException $e) {
    // Handle timeout
}
```

## Usage

### The `wait_for()` function

The `wait_for()` method is a general-purpose waiting function. It takes a
callback function as its first parameter, representing the condition to be met.
The function will repeatedly call this callback until the condition is met or
the specified timeout is reached.

```php
wait_for(
    callback: function () {
        // Your custom condition/callback logic here
        return true; // Change this based on your condition
    },
    timeout: 10,
    quiet: false,
    intervalMs: 100,
    message: 'Waiting for something to happen...',
);
```

> [!NOTE]
> you can also return null if you want to abort the waiting process. The
> function will throw an exception if the callback returns null.

### The `wait_for_port()` function

The `wait_for_port()` method waits for a network port to be accessible. It checks
if a connection can be established to the specified port on a given host within
the specified timeout. The method allows customization by providing options such
as the host.

Example:

```php
wait_for_port(
    port: 8080,
    host: '127.0.0.1',
    timeout: 15,
    quiet: false,
    intervalMs: 500,
    message: 'Waiting for port localhost:8080 to be accessible...',
);
```

### The `wait_for_url()` function

The `wait_for_url()` method waits for a URL to be accessible. It attempts to
open a connection to the specified URL within the specified timeout.

```php
wait_for_url(
    url: 'https://example.com',
    timeout: 10,
    quiet: false,
    intervalMs: 200,
    message: 'Waiting for https://example.com to be accessible...',
);
```

### The `wait_for_http_response()` function

The `wait_for_http_response()` function waits for a specified URL to return a
response assessed using a user-defined `$responseChecker` callback function.
It allows for a detailed validation of the response content.

Example validating the status code and the response content:

```php
wait_for_http_response(
    url: 'https://example.com',
    responseChecker: function (ResponseInterface $response) {
        return $response->getStatusCode() !== 200
        && u($response->getContent())->containsAny(['Example Domain']);
    },
    timeout: 2,
);
```

### The `wait_for_http_status()` function

The `wait_for_http_status()` function is a specialized version of
`wait_for_http_response()`, specifically designed to monitor a URL until it
returns a desired HTTP status code.

Example:

```php
wait_for_http_status(
    url: 'https://example.com/api',
    status: 200,
    timeout: 10,
    quiet: false,
    intervalMs: 300,
    message: 'Waiting for https://example.com/api to return HTTP 200',
);
```

### The `wait_for_http_request()` function

The `wait_for_http_request()` function waits for a request instead of sending
one: it listens on a URL of this machine until a `GET` request, or the `POST` of
a form, reaches its path. It answers it with a page, and returns the query
parameters of the `GET` request, or the fields of the form. The other requests,
like the one of the browser for the favicon, get a 404.

It is made for the OAuth login of a CLI: once the user accepts, the provider
sends the browser back to a loopback redirect URI, with a `code` or an `error`
in the query string. It also gets the values of a form served by
[`serve_php()`](serve-php.md#getting-the-values-of-a-form).

```php
{{ php("examples/advanced/wait_for/http_request.php") }}
```

- The URL must be an `http://` URL on `127.0.0.1` or `[::1]`, with a port: the
  redirect URI declared to the provider. `localhost` is refused, as the browser
  may connect to `[::1]` while Castor listens on `127.0.0.1`.
- The response body is sent as HTML.
- `$timeout` is 300 seconds by default, since someone has to act in the browser.
  There is no `$intervalMs` parameter.
- Castor listens with the built-in web server of PHP, like
  [`serve_php()`](serve-php.md#in-a-phar-or-a-static-binary): a static binary
  needs PHP, or a PHP CLI embedded with `--php-cli`.
- A `ProblemException` is thrown when the web server cannot start, for example
  when another program uses the port.

### The `wait_for_docker_container()` function

The `wait_for_docker_container()` function waits for a Docker container to be
ready. It checks if the container is running.
It can also wait for a specific check to be successful, by providing a
`$containerChecker` callback function.

Example:

```php
wait_for_docker_container(
    containerName: 'mysql-container',
    timeout: 30,
    quiet: false,
    intervalMs: 100,
    message: 'Waiting for my-container to be ready...',
    containerChecker: function ($containerId) {
        return run("docker exec $containerId mysql -uroot -proot -e 'SELECT 1'", context: context()->withAllowFailure())->isSuccessful();
    },
);
```
