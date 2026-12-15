<?php

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsTask;

use function Castor\import;

// Importing the castor.php file of a Composer package
import('composer://pyrech/castor-example');
// Importing another file of a Composer package
import('composer://pyrech/castor-example', file: 'foobar.php');
// Importing a Composer package not published on Packagist
import('composer://pyrech/castor-example-package-not-published');
// Importing a repository not using Composer
import('composer://pyrech/foobar');

#[AsTask(description: 'Use functions imported from remote packages')]
function remote_tasks(): void
{
    \pyrech\helloExample(); // from composer://pyrech/castor-example
    \pyrech\foobar(); // from composer://pyrech/foobar
}
