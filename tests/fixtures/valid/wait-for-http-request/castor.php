<?php

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsTask;

use function Castor\io;
use function Castor\wait_for_http_request;

#[AsTask]
function callback(string $url, int $timeout = 10): void
{
    $query = wait_for_http_request($url, 'Signed in, you can close this tab.', $timeout);

    io()->writeln(json_encode($query, \JSON_THROW_ON_ERROR));
}
