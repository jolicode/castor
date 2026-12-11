<?php

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\finder;
use function Castor\import;
use function Castor\io;
use function Castor\mount;
use function Castor\run;
use function Castor\with;

// The pages of the web examples run in the web server of PHP, not in Castor
foreach (finder()->files()->in(__DIR__ . '/examples')->name('*.php')->notPath('serve_php/wizard/') as $file) {
    import($file->getPathname());
}
import(__DIR__ . '/tools/docker/castor.php');
import(__DIR__ . '/tools/markdown/castor.php');
import(__DIR__ . '/tools/doc/castor.php');
import(__DIR__ . '/tools/php-cs-fixer/castor.php');
import(__DIR__ . '/tools/phpstan/castor.php');
import(__DIR__ . '/tools/static/castor.php');

mount(__DIR__ . '/tools/phar');
mount(__DIR__ . '/tools/release');
mount(__DIR__ . '/tools/watcher');

#[AsTask(description: 'Update all dependencies')]
function update(): void
{
    io()->title('Update all dependencies');

    with(\castor\phar\update(...), context: context()->withWorkingDirectory(__DIR__ . '/tools/phar'));
    \qa\cs\update();
    \qa\phpstan\update();

    io()->section('Update castor dependencies');
    run(['composer', 'update']);
}
