<?php

namespace Castor\Tests;

use Castor\Tests\Helper\OutputCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;

class RegisterPluginTest extends TaskTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        // Copied, as the path repositories lock the packages to their content
        $this->directory = sys_get_temp_dir() . '/castor-tests/register-plugin-' . uniqid();

        new Filesystem()->mirror(__DIR__ . '/fixtures/valid/remote-package-autoload', $this->directory);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testAPluginExposesTheTasksAndTheListenersItAutoloads(): void
    {
        $this->writeCastorFile("register_plugin('castor-test/plugin');");

        $process = $this->runTask(['plugin:hello'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('[plugin listener] before plugin:hello in ' . realpath($this->directory . '/registered') . "\n", $process->getOutput());
        $this->assertStringContainsString('Hello from the plugin', $process->getOutput());
        // In the working directory of the context, not in the one of the package
        $this->assertStringContainsString('Working directory: ' . realpath($this->directory . '/registered') . "\n", $process->getOutput());
        $this->assertStringNotContainsString('castor-test/plugin', $process->getErrorOutput());
    }

    public function testTheCastorFileTheContextsAndTheInternalTasksOfAPluginAreNotLoaded(): void
    {
        $this->writeCastorFile("register_plugin('castor-test/plugin');");

        $process = $this->runTask(['list', '--raw'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('plugin:hello', $process->getOutput());
        $this->assertStringNotContainsString('plugin:check', $process->getOutput());
        $this->assertStringNotContainsString('plugin:release', $process->getOutput());

        $process = $this->runTask(['list'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringNotContainsString('plugin-context', $process->getOutput());
    }

    public function testAPrefixIsPrependedToTheNamespaceOfTheTasks(): void
    {
        $this->writeCastorFile("register_plugin('castor-test/plugin', namespacePrefix: 'app');");

        $process = $this->runTask(['app:plugin:hello'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Hello from the plugin', $process->getOutput());
    }

    public function testTheInternalTasksOfAPluginAreOnlyInItsOwnRepository(): void
    {
        $process = $this->runTask(['list', '--raw'], $this->directory . '/plugin', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('plugin:release', $process->getOutput());
        $this->assertStringContainsString('plugin:hello', $process->getOutput());
        $this->assertStringContainsString('plugin:check', $process->getOutput());
    }

    /**
     * @param list<string> $kept
     * @param list<string> $excluded
     */
    #[DataProvider('provideTaskFilters')]
    public function testATaskFilterKeepsSomeTasks(string $code, array $kept, array $excluded): void
    {
        $this->writeCastorFile($code);

        $process = $this->runTask(['list', '--raw'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        foreach ($kept as $task) {
            $this->assertMatchesRegularExpression('{^' . preg_quote($task) . ' }m', $process->getOutput());
        }

        foreach ($excluded as $task) {
            $this->assertDoesNotMatchRegularExpression('{^' . preg_quote($task) . ' }m', $process->getOutput());
        }
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function provideTaskFilters(): iterable
    {
        yield 'only' => [
            "register_plugin('castor-test/plugin', taskFilter: Castor\\TaskFilter::only('plugin:hello'));",
            ['plugin:hello'],
            ['plugin:lint'],
        ];
        yield 'except, before the prefix' => [
            "register_plugin('castor-test/plugin', namespacePrefix: 'app', taskFilter: Castor\\TaskFilter::except('plugin:h*'));",
            ['app:plugin:lint'],
            ['app:plugin:hello', 'plugin:hello'],
        ];
        yield 'callback' => [
            "register_plugin('castor-test/plugin', taskFilter: fn (Castor\\Attribute\\AsTask \$task): bool => 'lint' === \$task->name);",
            ['plugin:lint'],
            ['plugin:hello'],
        ];
    }

    public function testTheTasksAndTheListenersOfAPluginRunInItsMount(): void
    {
        mkdir($this->directory . '/registered/project');
        $this->writeCastorFile("register_plugin('castor-test/plugin', mount: 'project');");

        $process = $this->runTask(['plugin:hello'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $directory = realpath($this->directory . '/registered/project');
        $this->assertStringContainsString('[plugin listener] before plugin:hello in ' . $directory . "\n", $process->getOutput());
        $this->assertStringContainsString('Working directory: ' . $directory . "\n", $process->getOutput());
    }

    public function testAPluginCanBeRegisteredSeveralTimes(): void
    {
        mkdir($this->directory . '/registered/a');
        mkdir($this->directory . '/registered/b');
        $this->writeCastorFile(<<<'PHP'
            register_plugin('castor-test/plugin', namespacePrefix: 'a', mount: 'a');
            register_plugin('castor-test/plugin', namespacePrefix: 'b', mount: 'b', taskFilter: Castor\TaskFilter::only('plugin:hello'));
            PHP);

        $process = $this->runTask(['list', '--raw'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('a:plugin:hello', $process->getOutput());
        $this->assertStringContainsString('a:plugin:lint', $process->getOutput());
        $this->assertStringContainsString('b:plugin:hello', $process->getOutput());
        $this->assertStringNotContainsString('b:plugin:lint', $process->getOutput());

        $process = $this->runTask(['b:plugin:hello'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $a = realpath($this->directory . '/registered/a');
        $b = realpath($this->directory . '/registered/b');
        $this->assertStringContainsString('Working directory: ' . $b . "\n", $process->getOutput());
        // Once, with the working directory of the first registration
        $this->assertSame(1, substr_count($process->getOutput(), '[plugin listener]'));
        $this->assertStringContainsString('[plugin listener] before b:plugin:hello in ' . $a . "\n", $process->getOutput());
        // Once per registration
        $this->assertStringContainsString('[plugin repeatable listener] in ' . $a . "\n", $process->getOutput());
        $this->assertStringContainsString('[plugin repeatable listener] in ' . $b . "\n", $process->getOutput());
    }

    public function testAListenerFilterKeepsSomeListeners(): void
    {
        $this->writeCastorFile("register_plugin('castor-test/plugin', listenerFilter: fn (Castor\\Attribute\\AsListener \$listener, ReflectionFunction \$function): bool => \$listener->repeatable);");

        $process = $this->runTask(['plugin:hello'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringNotContainsString('[plugin listener]', $process->getOutput());
        $this->assertStringContainsString('[plugin repeatable listener]', $process->getOutput());
        // The tasks are kept
        $this->assertStringContainsString('Hello from the plugin', $process->getOutput());
    }

    public function testThePrefixOfAPluginIsPrependedToTheAliasesOfItsTasks(): void
    {
        $this->writeCastorFile("register_plugin('castor-test/plugin', namespacePrefix: 'a');\nregister_plugin('castor-test/plugin', namespacePrefix: 'b');");

        $process = $this->runTask(['b:hi'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('[plugin listener] before b:plugin:hello', $process->getOutput());
    }

    public function testAPluginRegisteredByAMountedDirectoryGetsItsPrefix(): void
    {
        $this->writeCastorFile("register_plugin('castor-test/plugin');\nmount(__DIR__ . '/sub', namespacePrefix: 'shop');");
        mkdir($this->directory . '/registered/sub');
        file_put_contents($this->directory . '/registered/sub/castor.php', <<<'PHP'
            <?php

            use function Castor\register_plugin;

            register_plugin('castor-test/plugin');
            register_plugin('castor-test/plugin', namespacePrefix: 'x', taskFilter: Castor\TaskFilter::only('plugin:lint'));
            PHP);

        $process = $this->runTask(['list', '--raw'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertMatchesRegularExpression('{^plugin:hello }m', $process->getOutput());
        $this->assertMatchesRegularExpression('{^shop:plugin:hello }m', $process->getOutput());
        $this->assertMatchesRegularExpression('{^shop:x:plugin:lint }m', $process->getOutput());
    }

    public function testAMountedDirectoryCanRegisterAPluginTheProjectRequires(): void
    {
        $this->writeCastorFile("mount(__DIR__ . '/sub');");
        mkdir($this->directory . '/registered/sub');
        file_put_contents($this->directory . '/registered/sub/castor.php', <<<'PHP'
            <?php

            use function Castor\register_plugin;

            register_plugin('castor-test/plugin');
            PHP);

        $process = $this->runTask(['list', '--raw'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('plugin:hello', $process->getOutput());

        $process = $this->runTask(['list'], $this->directory . '/registered', needRemote: true);

        $this->assertStringNotContainsString('plugin-context', $process->getOutput());
    }

    #[DataProvider('providePluginLoadings')]
    public function testAPluginCompletesTheContextOfTheProject(string $code, string $mountedCode): void
    {
        $this->writeCastorFile($code . <<<'PHP'


            #[\Castor\Attribute\AsContext(default: true)]
            function project_context(): \Castor\Context
            {
                return new \Castor\Context(['name' => 'project']);
            }

            #[\Castor\Attribute\AsTask()]
            function show_context(): void
            {
                \Castor\io()->writeln(\sprintf('Context "%s" completed by "%s"', \Castor\variable('name'), \Castor\variable('completed_by', 'nobody')));
            }

            #[\Castor\Attribute\AsTask(enabled: "var('completed_by') == 'plugin'")]
            function enabled_by_the_plugin(): void
            {
            }
            PHP);
        mkdir($this->directory . '/registered/sub');
        file_put_contents($this->directory . '/registered/sub/castor.php', "<?php\n\n{$mountedCode}\n");

        $process = $this->runTask(['show-context'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Context "project" completed by "plugin"', $process->getOutput());

        $process = $this->runTask(['enabled-by-the-plugin'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function providePluginLoadings(): iterable
    {
        yield 'registered by the project' => ["register_plugin('castor-test/plugin');", ''];
        yield 'registered by a mounted directory' => ["mount(__DIR__ . '/sub');", "Castor\\register_plugin('castor-test/plugin');"];
        yield 'registered with a mount' => ["register_plugin('castor-test/plugin', mount: 'sub');", ''];
        yield 'registered several times' => ["register_plugin('castor-test/plugin');\nregister_plugin('castor-test/plugin', namespacePrefix: 'other');", ''];
        // Deprecated
        yield 'not registered' => ['', ''];
    }

    public function testATaskOfTheProjectWinsOverTheOneOfAPackageThatIsNotRegistered(): void
    {
        $this->writeCastorFile(<<<'PHP'
            #[\Castor\Attribute\AsTask(name: 'hello', namespace: 'plugin')]
            function project_hello(): void
            {
                \Castor\io()->writeln('Hello from the project');
            }
            PHP);

        $process = $this->runTask(['plugin:hello'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Hello from the project', $process->getOutput());
        $this->assertStringNotContainsString('Hello from the plugin', $process->getOutput());
    }

    #[DataProvider('provideErrors')]
    public function testErrors(string $code, string $error): void
    {
        $this->writeCastorFile($code);
        mkdir($this->directory . '/registered/sub');
        file_put_contents($this->directory . '/registered/sub/castor.php', <<<'PHP'
            <?php

            namespace Sub;

            #[\Castor\Attribute\AsTask(namespace: 'plugin')]
            function hello(): void
            {
            }
            PHP);

        $process = $this->runTask(['list'], $this->directory . '/registered', needRemote: true);

        $this->assertSame(1, $process->getExitCode());
        // Wrapped by the console
        $this->assertStringContainsString($error, preg_replace('{\s+}', ' ', str_replace(['  ', "\n"], '', OutputCleaner::cleanOutput($process->getErrorOutput()))) ?? '');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideErrors(): iterable
    {
        yield 'not installed' => [
            "register_plugin('castor-test/unknown');",
            'The package "castor-test/unknown" is not installed, require it with "castor composer require castor-test/unknown".',
        ];
        yield 'scheme' => [
            "register_plugin('composer://castor-test/plugin');",
            'The plugin "composer://castor-test/plugin" must be the name of a package, like "vendor/package", without "composer://".',
        ];
        yield 'task filter not returning a bool' => [
            "register_plugin('castor-test/plugin', taskFilter: fn () => 1);",
            'The task filter of the plugin "castor-test/plugin" must return a bool, "int" returned.',
        ];
        yield 'mount not existing' => [
            "register_plugin('castor-test/plugin', mount: 'unknown');",
            '/registered/unknown" the plugin "castor-test/plugin" is mounted in does not exist.',
        ];
        yield 'registered twice' => [
            "register_plugin('castor-test/plugin'); register_plugin('castor-test/plugin', taskFilter: Castor\\TaskFilter::only('plugin:lint'));",
            'The plugin "castor-test/plugin" is already registered without prefix: register it once, or with another prefix.',
        ];
        yield 'registered twice with the same prefix' => [
            "register_plugin('castor-test/plugin', namespacePrefix: 'app', mount: 'sub'); register_plugin('castor-test/plugin', namespacePrefix: 'app');",
            'The plugin "castor-test/plugin" is already registered with the prefix "app": register it once, or with another prefix.',
        ];
        yield 'task of the project' => [
            "#[Castor\\Attribute\\AsTask(namespace: 'plugin')] function hello(): void {} register_plugin('castor-test/plugin');",
            'The task "plugin:hello" of the plugin "castor-test/plugin" is already defined by the project: register the plugin with another prefix, or filter its tasks.',
        ];
        yield 'alias of the project' => [
            "#[Castor\\Attribute\\AsTask(aliases: ['hi'])] function project_hello(): void {} register_plugin('castor-test/plugin');",
            'The alias "hi" of the task "plugin:hello" of the plugin "castor-test/plugin" is already defined by the project: register the plugin with another prefix, or filter its tasks.',
        ];
        yield 'task of a directory mounted after the plugin' => [
            "register_plugin('castor-test/plugin'); mount(__DIR__ . '/sub');",
            'The task "plugin:hello" of the project is already defined by the plugin "castor-test/plugin": filter the tasks of the plugin, or register it with a prefix.',
        ];
        yield 'listener filter not returning a bool' => [
            "register_plugin('castor-test/plugin', listenerFilter: fn () => null);",
            'The listener filter of the plugin "castor-test/plugin" must return a bool, "null" returned.',
        ];
        yield 'not a package name' => [
            "register_plugin('plugin');",
            'The plugin "plugin" must be the name of a package, like "vendor/package".',
        ];
    }

    public function testNothingIsLoadedWhenTheRemotePackagesAreDisabled(): void
    {
        $this->writeCastorFile("register_plugin('castor-test/unknown');");

        $process = $this->runTask(['list'], $this->directory . '/registered');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Could not import "castor-test/unknown": Remote imports are disabled.', $process->getErrorOutput());
    }

    public function testAnInstalledPluginIsNotExposedWhenTheRemotePackagesAreDisabled(): void
    {
        $this->writeCastorFile("register_plugin('castor-test/plugin');");

        // Installs the packages
        $process = $this->runTask(['list', '--raw'], $this->directory . '/registered', needRemote: true);
        $this->assertStringContainsString('plugin:hello', $process->getOutput());

        // Their autoloader is still loaded
        $process = $this->runTask(['list', '--raw'], $this->directory . '/registered');

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringNotContainsString('plugin:hello', $process->getOutput());
    }

    public function testRequiringAPluginRegistersItInTheCastorFile(): void
    {
        $this->writeCastorFile('', 'required');
        $castorFile = $this->directory . '/required/castor.php';

        $process = $this->runTask(['composer', 'require', 'castor-test/plugin:*@dev'], $this->directory . '/required', needRemote: true, env: ['SHELL_INTERACTIVE' => '1'], input: "\n");

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Added "register_plugin(\'castor-test/plugin\');" to castor.php.', preg_replace('{\s+}', ' ', $process->getErrorOutput()) ?? '');
        $this->assertStringEqualsFile($castorFile, <<<'PHP'
            <?php

            \defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

            use function Castor\register_plugin;

            register_plugin('castor-test/plugin');

            PHP);

        $process = $this->runTask(['plugin:hello'], $this->directory . '/required', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Hello from the plugin', $process->getOutput());

        // Removing it only reminds to remove the call
        $code = (string) file_get_contents($castorFile);
        $process = $this->runTask(['--no-remote', 'composer', 'remove', 'castor-test/plugin'], $this->directory . '/required', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('The package "castor-test/plugin" is no longer required: remove its "register_plugin()" call from castor.php', preg_replace('{\s+}', ' ', str_replace("\n !", "\n", $process->getErrorOutput())) ?? '');
        $this->assertStringEqualsFile($castorFile, $code);
    }

    public function testRequiringAPluginWithoutInteractionTellsHowToRegisterIt(): void
    {
        $this->writeCastorFile('', 'required');
        $castorFile = $this->directory . '/required/castor.php';
        $code = (string) file_get_contents($castorFile);

        $process = $this->runTask(['composer', 'require', 'castor-test/plugin:*@dev', '--no-interaction'], $this->directory . '/required', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        // Without the borders of the note
        $this->assertStringContainsString('add "use function Castor\register_plugin;" and "register_plugin(\'castor-test/plugin\');" to your castor.php file', preg_replace('{\s+}', ' ', str_replace("\n !", "\n", $process->getErrorOutput())) ?? '');
        $this->assertStringEqualsFile($castorFile, $code);
    }

    public function testAPluginRegisteredBeforeBeingRequiredCanBeRequired(): void
    {
        $this->writeCastorFile("register_plugin('castor-test/plugin');", 'required');

        $process = $this->runTask(['composer', 'require', 'castor-test/plugin:*@dev', '--no-interaction'], $this->directory . '/required', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Could not import "castor-test/plugin": The package is not installed.', $process->getErrorOutput());

        $process = $this->runTask(['plugin:hello'], $this->directory . '/required', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Hello from the plugin', $process->getOutput());
    }

    private function writeCastorFile(string $code, string $directory = 'registered'): void
    {
        $use = '' === $code ? '' : "\nuse function Castor\\mount;\nuse function Castor\\register_plugin;\n\n" . $code . "\n";

        file_put_contents($this->directory . '/' . $directory . '/castor.php', <<<PHP
            <?php

            \\defined('CASTOR_USE_CHDIR') || \\define('CASTOR_USE_CHDIR', true);
            {$use}
            PHP);
    }
}
