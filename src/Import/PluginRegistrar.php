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
    /**
     * The prefixes each plugin is registered with, by name: a plugin can be
     * registered several times, like once per application of a monorepo, but
     * only once with the same prefix.
     *
     * @var array<string, list<?string>>
     */
    private array $plugins = [];

    public function __construct(
        private readonly Composer $composer,
        private readonly Kernel $kernel,
        private readonly string $rootDir,
    ) {
    }

    /**
     * @param ?callable(\Castor\Attribute\AsTask): bool                          $taskFilter
     * @param ?callable(\Castor\Attribute\AsListener, \ReflectionFunction): bool $listenerFilter
     */
    public function register(string $package, ?string $namespacePrefix = null, ?callable $taskFilter = null, ?string $mount = null, ?callable $listenerFilter = null): void
    {
        if (str_contains($package, '://')) {
            throw new \InvalidArgumentException(\sprintf('The plugin "%s" must be the name of a package, like "vendor/package", without "%s".', $package, strstr($package, '://', true) . '://'));
        }

        if (!preg_match('#^[^/\s]+/[^/\s]+$#', $package)) {
            throw new \InvalidArgumentException(\sprintf('The plugin "%s" must be the name of a package, like "vendor/package".', $package));
        }

        $workingDirectory = null;

        if (null !== $mount) {
            $workingDirectory = Path::makeAbsolute($mount, $this->rootDir);

            if (!is_dir($workingDirectory)) {
                throw new ImportError(\sprintf('The directory "%s" the plugin "%s" is mounted in does not exist.', $workingDirectory, $package));
            }
        }

        // A plugin registered by a mounted directory gets its prefix, like its tasks
        if (null !== $mountPrefix = $this->kernel->getLoadingNamespacePrefix()) {
            $namespacePrefix = null === $namespacePrefix ? $mountPrefix : $mountPrefix . ':' . $namespacePrefix;
        }

        if (\in_array($namespacePrefix, $this->plugins[$package] ?? [], true)) {
            $registered = null === $namespacePrefix ? 'without prefix' : \sprintf('with the prefix "%s"', $namespacePrefix);

            throw new ImportError(\sprintf('The plugin "%s" is already registered %s: register it once, or with another prefix.', $package, $registered));
        }

        $repeated = isset($this->plugins[$package]);
        $this->plugins[$package][] = $namespacePrefix;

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
            repeated: $repeated,
            taskFilter: null === $taskFilter ? null : $taskFilter(...),
            listenerFilter: null === $listenerFilter ? null : $listenerFilter(...),
        ));
    }
}
