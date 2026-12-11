<?php

namespace wait_for;

use Castor\Attribute\AsTask;
use Castor\Exception\ProblemException;

use function Castor\io;
use function Castor\wait_for_http_request;

#[AsTask(description: 'Sign in with OAuth, and wait for the browser that the provider sends back')]
function http_request(): void
{
    // The redirect URI declared to the provider
    $redirectUri = 'http://127.0.0.1:8765/callback';
    $state = bin2hex(random_bytes(16));

    io()->writeln('Open this page to sign in: https://provider.example/authorize?' . http_build_query([
        'client_id' => 'my-client-id',
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'state' => $state,
    ]));

    $query = wait_for_http_request($redirectUri, 'Back to the terminal: you can close this tab.');

    if (($query['state'] ?? null) !== $state) {
        throw new ProblemException('The redirect does not come from this login.');
    }

    $error = $query['error'] ?? null;
    if (\is_string($error)) {
        throw new ProblemException("The login failed: {$error}.");
    }

    // Exchange $query['code'] for a token

    io()->success('Signed in.');
}
