<?php

namespace Castor\Import;

use Castor\Import\Exception\ImportError;
use Castor\Import\Remote\Composer;
use Castor\Kernel;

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
    ) {
    }

    /**
     * @param ?callable(\Castor\Attribute\AsTask): bool $taskFilter
     */
    public function register(string $package, ?string $prefix = null, ?callable $taskFilter = null): void
    {
        if (str_contains($package, '://')) {
            throw new \InvalidArgumentException(\sprintf('The plugin "%s" must be the name of a package, like "vendor/package", without "%s".', $package, strstr($package, '://', true) . '://'));
        }

        if (!preg_match('#^[^/\s]+/[^/\s]+$#', $package)) {
            throw new \InvalidArgumentException(\sprintf('The plugin "%s" must be the name of a package, like "vendor/package".', $package));
        }

        if (\array_key_exists($package, $this->plugins)) {
            if ($this->plugins[$package] !== $prefix) {
                throw new ImportError(\sprintf('The plugin "%s" is already registered %s, it cannot be registered %s too.', $package, self::describePrefix($this->plugins[$package]), self::describePrefix($prefix)));
            }

            if (null !== $taskFilter) {
                throw new ImportError(\sprintf('The plugin "%s" is already registered, it cannot be registered again with a task filter.', $package));
            }

            return;
        }

        $this->plugins[$package] = $prefix;

        if (!$packageDirectory = $this->composer->findInstalledPackage($package)) {
            // The remote packages are disabled, but their autoloader may be loaded
            $this->kernel->addSkippedPackage($package);

            return;
        }

        $this->kernel->addMount(new Mount(
            $packageDirectory,
            allowEmptyEntrypoint: true,
            namespacePrefix: $prefix,
            allowRemotePackage: false,
            package: $package,
            plugin: true,
            taskFilter: null === $taskFilter ? null : $taskFilter(...),
        ));
    }

    private static function describePrefix(?string $prefix): string
    {
        return null === $prefix ? 'without prefix' : \sprintf('with the prefix "%s"', $prefix);
    }
}
