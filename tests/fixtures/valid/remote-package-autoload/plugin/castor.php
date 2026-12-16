<?php

namespace CastorTest\Plugin;

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsTask;

#[AsTask(namespace: 'plugin', description: 'A task of the castor.php of the plugin')]
function check(): void
{
}
