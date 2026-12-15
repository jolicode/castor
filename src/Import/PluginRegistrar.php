<?php

namespace Castor\Import;

use Castor\Import\Exception\ImportError;
use Castor\Import\Remote\Composer;
use Castor\Kernel;
use Symfony\Component\Filesystem\Path;

/**
 * Exposes the tasks and the listeners of a plugin, a Composer package required
 * in castor.composer.json: the ones of the files it autoloads.
 *
 * @internal
 */
class PluginRegistrar
{
    /** @var array<string, ?string> The plugins registered, by name, with their prefix */
    private array $plugins = [];

    public function __construct(
        private readonly Composer $composer,
        private readonly Kernel $kernel,
        private readonly string $rootDir,
    ) {
    }

    /**
     * @param ?callable(\Castor\Attribute\AsTask): bool $taskFilter
     */
    public function register(string $package, ?string $namespacePrefix = null, ?callable $taskFilter = null, ?string $mount = null): void
    {
        if (str_contains($package, '://')) {
            throw new \InvalidArgumentException(\sprintf('The plugin "%s" must be the name of a package, like "vendor/package", without "%s".', $package, strstr($package, '://', true) . '://'));
        }

        if (!preg_match('#^[^/\s]+/[^/\s]+$#', $package)) {
            throw new \InvalidArgumentException(\sprintf('The plugin "%s" must be the name of a package, like "vendor/package".', $package));
        }

        if (\array_key_exists($package, $this->plugins)) {
            if ($this->plugins[$package] !== $namespacePrefix) {
                throw new ImportError(\sprintf('The plugin "%s" is already registered %s, it cannot be registered %s too.', $package, self::describePrefix($this->plugins[$package]), self::describePrefix($namespacePrefix)));
            }

            if (null !== $taskFilter || null !== $mount) {
                throw new ImportError(\sprintf('The plugin "%s" is already registered, it cannot be registered again with a task filter or a mount.', $package));
            }

            return;
        }

        $workingDirectory = null;

        if (null !== $mount) {
            $workingDirectory = Path::makeAbsolute($mount, $this->rootDir);

            if (!is_dir($workingDirectory)) {
                throw new ImportError(\sprintf('The directory "%s" the plugin "%s" is mounted in does not exist.', $workingDirectory, $package));
            }
        }

        $this->plugins[$package] = $namespacePrefix;

        if (!$packageDirectory = $this->composer->findInstalledPackage($package)) {
            // The remote packages are disabled, but their autoloader may be loaded
            $this->kernel->addSkippedPackage($package);

            return;
        }

        $this->kernel->addMount(new Mount(
            $packageDirectory,
            allowEmptyEntrypoint: true,
            namespacePrefix: $namespacePrefix,
            allowRemotePackage: false,
            workingDirectory: $workingDirectory,
            package: $package,
            plugin: true,
            taskFilter: null === $taskFilter ? null : $taskFilter(...),
        ));
    }

    private static function describePrefix(?string $namespacePrefix): string
    {
        return null === $namespacePrefix ? 'without prefix' : \sprintf('with the prefix "%s"', $namespacePrefix);
    }
}
