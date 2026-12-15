<?php

namespace Castor\Import;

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
    /** @var array<string, true> The plugins registered, by name */
    private array $plugins = [];

    public function __construct(
        private readonly Composer $composer,
        private readonly Kernel $kernel,
    ) {
    }

    public function register(string $package): void
    {
        if (str_contains($package, '://')) {
            throw new \InvalidArgumentException(\sprintf('The plugin "%s" must be the name of a package, like "vendor/package", without "%s".', $package, strstr($package, '://', true) . '://'));
        }

        if (!preg_match('#^[^/\s]+/[^/\s]+$#', $package)) {
            throw new \InvalidArgumentException(\sprintf('The plugin "%s" must be the name of a package, like "vendor/package".', $package));
        }

        if (isset($this->plugins[$package])) {
            return;
        }

        $this->plugins[$package] = true;

        if (!$packageDirectory = $this->composer->findInstalledPackage($package)) {
            // The remote packages are disabled, but their autoloader may be loaded
            $this->kernel->addSkippedPackage($package);

            return;
        }

        $this->kernel->addMount(new Mount(
            $packageDirectory,
            allowEmptyEntrypoint: true,
            allowRemotePackage: false,
            package: $package,
            plugin: true,
        ));
    }
}
