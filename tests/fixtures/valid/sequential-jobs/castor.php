<?php

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsTask;

use function Castor\io;
use function Castor\job;
use function Castor\parallel;
use function Castor\run;

#[AsTask]
function reused(): void
{
    job('install', static fn () => run('echo "Installing"; sleep 0.2'));
    job('build', static fn () => run('echo "Building"; sleep 0.2'));
    job('install', static fn () => run('echo "Updating"; sleep 0.2'));
}

#[AsTask]
function interleaved(): void
{
    job('install', static fn () => run('echo "Installing"; sleep 0.2'));
    io()->writeln('Between the jobs');
    job('install', static fn () => run('echo "Updating"; sleep 0.2'));
    run('echo "Outside of the jobs"');
}

#[AsTask]
function failure(): void
{
    job('install', static fn () => run('echo "Installing"; sleep 0.2'));
    job('test', static fn () => run('echo "Test 1: OK"; echo "Test 2: KO" >&2; exit 1'));
}

#[AsTask]
function echoing(): void
{
    job('echo', static function (): void {
        echo "Echoed\n";
        run('sleep 0.2');
    });
}

#[AsTask]
function many(): void
{
    foreach (range(1, 8) as $i) {
        job("job {$i}", static fn () => run("echo 'Job {$i}'; sleep 0.1"));
    }
}

#[AsTask]
function nested(): void
{
    job('ci', static function (): void {
        run('echo "Preparing"');
        parallel(
            lint: static fn () => run('echo "Linting"; sleep 0.2'),
            test: static fn () => run('echo "Testing"; sleep 0.3'),
        );
        run('echo "Reporting"');
    });
}
