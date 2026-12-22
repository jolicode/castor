<?php

namespace Castor\Tests;

use Symfony\Component\Filesystem\Filesystem;

class MountContextTest extends TaskTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/castor-tests/mount-context-' . uniqid();

        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->directory . '/castor.php', <<<'PHP'
            <?php

            use Castor\Attribute\AsContext;
            use Castor\Attribute\AsTask;
            use Castor\Context;

            use function Castor\io;
            use function Castor\mount;
            use function Castor\variable;

            \defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

            mount(__DIR__ . '/mounted');

            #[AsContext(name: 'project')]
            function project_context(): Context
            {
                return new Context(['from' => 'project']);
            }

            #[AsTask()]
            function show_context(): void
            {
                io()->writeln(\sprintf('Context from "%s" completed by "%s"', variable('from'), variable('completed_by', 'nobody')));
            }
            PHP);
        $filesystem->dumpFile($this->directory . '/mounted/castor.php', <<<'PHP'
            <?php

            namespace mounted;

            use Castor\Attribute\AsContext;
            use Castor\Attribute\AsListener;
            use Castor\Context;
            use Castor\Event\ContextCreatedEvent;

            #[AsContext(name: 'mounted')]
            function mounted_context(): Context
            {
                return new Context(['from' => 'mounted']);
            }

            #[AsListener(ContextCreatedEvent::class)]
            function complete_context(ContextCreatedEvent $event): void
            {
                $event->context = $event->context->withData(['completed_by' => 'mounted']);
            }
            PHP);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testAMountedDirectoryCompletesTheContextOfTheProject(): void
    {
        $process = $this->runTask(['show-context'], $this->directory);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Context from "project" completed by "mounted"', $process->getOutput());
    }

    public function testTheContextOfAMountedDirectoryCanBeUsedByTheProject(): void
    {
        $process = $this->runTask(['show-context', '--context', 'mounted'], $this->directory);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Context from "mounted" completed by "mounted"', $process->getOutput());
    }
}
