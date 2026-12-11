<?php

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsTask;

use function Castor\io;
use function Castor\serve_php;

#[AsTask(description: 'Start the web interface and print its URL')]
function web(): void
{
    $server = serve_php(__DIR__ . '/web');
    io()->writeln("URL: {$server->url}");
    $server->wait();
}

#[AsTask]
function web_without_document_root(): void
{
    serve_php(__DIR__ . '/missing');
}
