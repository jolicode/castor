<?php

namespace Castor\Tests;

class WorkingDirectoryTest extends TaskTestCase
{
    public function testTheCurrentDirectoryIsTheProjectRootWhateverCastorIsInvokedFrom(): void
    {
        $process = $this->runTask(['cwd'], '{{ base }}/tests/fixtures/valid/working-directory/sub');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertSame(<<<'TXT'
            cwd: working-directory
            context: working-directory
            run: working-directory
            fs: found castor.php

            TXT, $process->getOutput());
    }

    public function testTheCurrentDirectoryIsLeftAloneWithoutTheConstant(): void
    {
        $process = $this->runTask(['cwd'], '{{ base }}/tests/fixtures/valid/working-directory-legacy/sub');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        // Not in the output, which may be piped to another command or redirected to a file
        $this->assertStringContainsString('Not defining the "CASTOR_USE_CHDIR" constant is deprecated', $process->getErrorOutput());
        $this->assertSame(<<<'TXT'
            cwd: sub
            context: working-directory-legacy
            run: working-directory-legacy
            fs: castor.php not found

            TXT, $process->getOutput());
    }

    public function testAMountedCastorFileCanDefineTheConstantToo(): void
    {
        // Both castor.php files are loaded in the same process, so a bare define() in the
        // mounted one would raise "Constant CASTOR_USE_CHDIR already defined", which the
        // error handler turns into an exception. The guarded form keeps them compatible.
        $process = $this->runTask(['mounted-cwd'], '{{ base }}/tests/fixtures/valid/working-directory-mount');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertSame("mounted: mounted\n", $process->getOutput());
    }

    public function testTheCurrentDirectoryFollowsAWithWorkingDirectoryBlock(): void
    {
        $process = $this->runTask(['cwd-with'], '{{ base }}/tests/fixtures/valid/working-directory');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertSame(<<<'TXT'
            inside: sub
            inside run: sub
            outside: working-directory

            TXT, $process->getOutput());
    }

    public function testTheDeprecatedWorkingDirectoryArgumentOfWithStillWorks(): void
    {
        $process = $this->runTask(['cwd-with-deprecated-argument'], '{{ base }}/tests/fixtures/valid/working-directory');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Passing the "workingDirectory" argument(s) to with() is deprecated, pass them to the context instead: with($callback, context: new Context()->with(workingDirectory: ...)).', $process->getErrorOutput());
        $this->assertSame(<<<'TXT'
            inside: sub
            inside run: sub
            outside: working-directory

            TXT, $process->getOutput());
    }
}
