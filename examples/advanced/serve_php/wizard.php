<?php

namespace serve_php;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\io;
use function Castor\serve_php;
use function Castor\wait_for_http_request;

#[AsTask(description: 'Serve a setup wizard, and get the values of its form')]
function wizard(): void
{
    // Only the wizard knows the path: another web page cannot send values to it
    $doneUrl = 'http://127.0.0.1:8766/' . bin2hex(random_bytes(16));
    $server = serve_php(__DIR__ . '/wizard', context()->withEnvironment(['WIZARD_DONE_URL' => $doneUrl]));
    io()->writeln("Open {$server->url} to set up the project.");

    // The server stops as soon as the values arrive: this page cannot load the
    // style sheet from it
    $style = file_get_contents(__DIR__ . '/wizard/style.css');
    $savedPage = <<<HTML
        <!doctype html>
        <html lang="en">
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Saved</title>
        <style>{$style}</style>
        <label>Done <progress value="1" max="1"></progress></label>
        <h1>Saved</h1>
        <p>Go back to your terminal: you can close this tab.</p>
        HTML;

    try {
        $values = wait_for_http_request($doneUrl, $savedPage, timeout: 1800);
    } finally {
        $server->stop();
    }

    // Save the values, in a configuration file for example

    io()->success('Saved: ' . json_encode($values, \JSON_THROW_ON_ERROR));
}
