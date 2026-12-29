<?php

namespace Castor\Tests\Slow;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Process;

class RepackHelper
{
    public static function setupRepackedCastorApp(string $castorAppDirName): string
    {
        $castorAppDirPath = sys_get_temp_dir() . '/' . $castorAppDirName;

        $fs = new Filesystem();
        $fs->remove($castorAppDirPath);
        $fs->mkdir($castorAppDirPath);
        $fs->dumpFile($castorAppDirPath . '/castor.composer.json', <<<'JSON'
            {
                "config": {
                    "sort-packages": true
                },
                "require": {
                    "pyrech/castor-example": "^1.0"
                }
            }
            JSON
        );

        $fs->dumpFile($castorAppDirPath . '/castor.php', <<<'PHP'
            <?php

            defined('CASTOR_USE_CHDIR') || define('CASTOR_USE_CHDIR', true);

            use Castor\Attribute\AsTask;

            use function Castor\import;
            use function Castor\io;
            use function Castor\run;

            import('composer://pyrech/castor-example');

            #[AsTask()]
            function hello(): void
            {
                echo "hello";
            }

            #[AsTask()]
            function ls(): void
            {
                run(['ls', 'my-app.linux-amd64.phar']);
            }

            #[AsTask()]
            function timezone(): void
            {
                io()->write(date_default_timezone_get());
            }
            PHP
        );

        // Only for the compile test
        $fs->dumpFile($castorAppDirPath . '/php.ini', <<<'INI'
            date.timezone=Arctic/Longyearbyen
            INI
        );

        return $castorAppDirPath;
    }

    public static function repackApp(
        string $castorBin,
        string $castorAppDirPath,
        array $repackArgs = [],
        bool $useGithubRelease = false,
    ): string {
        $command = [
            $castorBin,
            'repack',
            '--os', 'linux',
            ...$repackArgs,
        ];

        // In the test suite, we do not use the phar from github, because it
        // forbid us to test unreleased version. So we need to repack the app with
        // the current castor version
        if ($useGithubRelease) {
            $command[] = '--castor-version';
            $command[] = 'v1.2.0';
            // This release predates the attestations
            $command[] = '--allow-unattested';
        } else {
            $castorPhar = __DIR__ . '/../../tools/phar/build/castor.linux-amd64.phar';
            if (self::isPharOutdated($castorPhar)) {
                // Not with $castorBin, which can be the phar to replace
                new Process([__DIR__ . '/../../bin/castor', 'castor:phar:linux'], cwd: __DIR__ . '/../..', timeout: 5 * 60)->mustRun();
            }
            $command[] = '--castor-phar';
            $command[] = $castorPhar;
        }

        $process = new Process($command, cwd: $castorAppDirPath);
        if ($_SERVER['GITHUB_TOKEN'] ?? false) {
            $process->setEnv(['GITHUB_TOKEN' => $_SERVER['GITHUB_TOKEN']]);
        }
        $process->mustRun();

        return $castorAppDirPath . '/my-app.linux-amd64.phar';
    }

    private static function isPharOutdated(string $castorPhar): bool
    {
        if (!file_exists($castorPhar)) {
            return true;
        }

        $builtAt = filemtime($castorPhar);
        $root = \dirname(__DIR__, 2);
        $sources = [
            $root . '/bin/castor',
            $root . '/src',
            // With the directories, whose date changes when a file is removed
            ...array_keys(iterator_to_array(new Finder()->in($root . '/src'))),
            $root . '/tools/phar/box.linux-amd64.json',
            $root . '/vendor/composer/installed.php',
        ];

        return array_any($sources, static fn (string $source): bool => filemtime($source) > $builtAt);
    }
}
