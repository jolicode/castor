<?php

namespace job;

use Castor\Attribute\AsTask;
use Castor\Runner\Job\Job;

use function Castor\get_job;
use function Castor\io;
use function Castor\job;
use function Castor\run;

#[AsTask(description: 'Organizes the output of the commands of a task in jobs, one after the other')]
function sequential(bool $fail = false): void
{
    // The output of the function, and the one of the commands it runs, are
    // shown together, under the name of the job
    job('install', static function (): void {
        run('sleep 0.3; echo "Resolving dependencies"; sleep 0.3; echo "Installed 42 packages"');
    });

    // The function receives its job, and sets the status shown next to its
    // name
    job('test', static function (Job $job) use ($fail): void {
        $job->setStatus('running the test suite');
        io()->writeln("Running the test suite in the job \"{$job->name}\"");
        run_tests($fail);
        $job->setStatus('all tests passed');
    });

    // A job can run again: its output is shown with the one of its first run
    job('install', static fn () => run('sleep 0.3; echo "Dependencies are up to date"'));

    io()->success('Done.');
}

function run_tests(bool $fail): void
{
    // get_job() returns the job the code runs in
    io()->writeln(\sprintf('Still in the job "%s"', get_job()?->name));

    run('sleep 0.3; echo "Test 1: OK"');
    if ($fail) {
        run('echo "Test 2: KO" >&2; exit 1');
    }
}
