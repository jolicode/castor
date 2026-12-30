<?php

namespace CastorTest\Tooled;

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsTask;

use function Castor\io;
use function CastorTest\Functions\shout;

#[AsTask(namespace: 'tooled', description: 'A task of the repository of the plugin, with a package of its castor.composer.json')]
function release(): void
{
    io()->writeln(shout('released'));
}
