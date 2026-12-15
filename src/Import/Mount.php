<?php

namespace Castor\Import;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** @internal */
#[Exclude]
final readonly class Mount
{
    /**
     * @param ?string                                                            $package        The name of the package, for a Composer package like "composer://vendor/package"
     * @param bool                                                               $plugin         Registered with register_plugin(): only the tasks and the listeners of the files the
     *                                                                                           package autoloads are exposed, its castor.php file is not loaded
     * @param ?\Closure(\Castor\Attribute\AsTask): bool                          $taskFilter     Whether to keep each task of a plugin
     * @param bool                                                               $repeated       A plugin registered again: its functions are already defined
     * @param ?\Closure(\Castor\Attribute\AsListener, \ReflectionFunction): bool $listenerFilter Whether to keep each listener of a plugin
     */
    public function __construct(
        public string $path,
        public bool $allowEmptyEntrypoint = false,
        public ?string $namespacePrefix = null,
        public bool $allowRemotePackage = true,
        public ?string $file = null,
        public ?string $workingDirectory = null,
        public ?string $package = null,
        public bool $plugin = false,
        public bool $repeated = false,
        public ?\Closure $taskFilter = null,
        public ?\Closure $listenerFilter = null,
    ) {
    }
}
