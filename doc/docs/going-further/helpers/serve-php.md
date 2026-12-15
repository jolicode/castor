---
description: >
  Learn how to start the built-in web server of PHP from a task with the
  `serve_php()` function, even in a compiled application.
---

# Serving a web interface

This document explains how to start a web server from a task.

## The `serve_php()` function

The `serve_php()` function starts the [built-in web
server](https://www.php.net/manual/en/features.commandline.webserver.php) of PHP
on a directory, and returns once it accepts requests. The system picks a free
port, given by the `url` property of the server. Call `wait()` to serve until
CTRL+C, which stops the server but not the task:

```php
#[AsTask()]
function web(): void
{
    $server = serve_php(__DIR__ . '/web');
    open($server->url);
    $server->wait();
}
```

To use the server while the task does something else, call `stop()` when the
task no longer needs it. The server also stops when the task ends, or when the
`$server` variable is gone: keep it while the server is needed.

The server runs 4 workers, so a slow request does not block the others. Windows
does not support them.

The `$context` parameter gives the working directory and the environment of the
server: the pages read its environment variables with `getenv()`.

> [!WARNING]
> The built-in web server is meant for local use. It only listens on
> `127.0.0.1`, but protect the pages that trigger actions: any process of the
> machine, or any web page opened in a browser, can reach it.

## Getting the values of a form

A task can serve a whole web application, like a wizard of several pages, and
get the values of its form: the last page sends them to a URL that
[`wait_for_http_request()`](wait-for.md#the-wait_for_http_request-function)
listens on. Put a random part in its path, so that another web page cannot send
values to it:

```php
{{ php("examples/advanced/serve_php/wizard.php") }}
```

Its pages read the URL in their environment, and the last one sends the values
with a form:

```php
{{ php("examples/advanced/serve_php/wizard/index.php", strip_header=False) }}
```

## In a phar or a static binary

A web server cannot serve a directory from inside a phar: Castor copies it to a
temporary directory, and removes it when the server stops. Use `__DIR__` to give
the path of a directory of your application.

A static binary does not include the web server of PHP, so Castor uses the `php`
of the `PATH`. To run on a machine without PHP, [compile your application with a
PHP CLI](../extending-castor/compile.md#running-a-web-server).
