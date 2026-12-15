<?php

namespace CastorTest\Tooled;

use Castor\Attribute\AsTask;

use function Castor\io;

#[AsTask(namespace: 'tooled', description: 'A task autoloaded by the plugin')]
function hello(): void
{
    io()->writeln('Hello from the tooled plugin');
}
