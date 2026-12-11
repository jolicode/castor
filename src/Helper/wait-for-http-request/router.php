<?php

// The router of the PHP web server started by wait_for_http_request(): it
// answers the requests on the path with the response body, and prints their
// parameters for the task

if (parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH) !== getenv('CASTOR_HTTP_REQUEST_PATH')) {
    http_response_code(404);

    return;
}

// Answers first, as the task stops the server once it reads the parameters. A
// browser gets the response at once: the server sends it before the end of the
// script to HTTP/1.1 clients only
$responseBody = getenv('CASTOR_HTTP_REQUEST_RESPONSE_BODY');
header('Cache-Control: no-store');
// @phpstan-ignore argument.type (Castor always sets the variable)
header('Content-Length: ' . \strlen($responseBody));
header('Referrer-Policy: no-referrer');
echo $responseBody;
flush();

// The server logs on its standard error: its standard output is left to the parameters
file_put_contents('php://stdout', json_encode('POST' === $_SERVER['REQUEST_METHOD'] ? $_POST : $_GET, \JSON_THROW_ON_ERROR) . "\n");
