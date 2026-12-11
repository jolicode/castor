<?php

namespace arguments;

use Castor\Attribute\AsTask;

use function Castor\io;

enum Environment: string
{
    case Dev = 'dev';
    case Staging = 'staging';
    case Prod = 'prod';
}

#[AsTask(description: 'Promotes a release from an environment to another, given as enums')]
function enum_argument(Environment $to, Environment $from = Environment::Dev): void
{
    io()->writeln(\sprintf('Promoting the release of %s to %s.', $from->value, $to->value));
}
