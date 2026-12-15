<?php

namespace Castor\Import\Remote;

use Composer\Command\SelfUpdateCommand;
use Composer\Composer as ComposerInstance;
use Composer\Console\Application as BaseApplication;
use Composer\Factory;
use Composer\Json\JsonFile;
use Composer\Package\BasePackage;
use Composer\Package\Link;
use Composer\Package\Locker;
use Composer\Package\Version\VersionParser;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** @internal */
#[Exclude]
final class ComposerApplication extends BaseApplication
{
    private ?ComposerInstance $configured = null;

    /**
     * @param string|null                                 $castorPluginLockFile The lock file of the remote packages, when Composer runs on the
     *                                                                          composer.json of a Castor plugin, in its own repository
     * @param array{name: string, directory: string}|null $selfPlugin           The Castor plugin the castor.composer.json
     *                                                                          belongs to the repository of, which the repository requires from itself
     */
    public function __construct(
        private readonly BundledPackages $bundledPackages,
        private readonly bool $useBundledPackages = true,
        private readonly ?string $castorPluginLockFile = null,
        private readonly ?array $selfPlugin = null,
    ) {
        parent::__construct();
    }

    /**
     * @phpstan-return ($required is true ? ComposerInstance : ComposerInstance|null)
     */
    public function getComposer(bool $required = true, ?bool $disablePlugins = null, ?bool $disableScripts = null): ?ComposerInstance
    {
        $composer = parent::getComposer($required, $disablePlugins, $disableScripts);

        // Composer builds a new instance once a command modified
        // castor.composer.json (like "require" does), so it is configured
        // again on every instance
        if (!$composer || $composer === $this->configured) {
            return $composer;
        }

        if ($this->useBundledPackages) {
            // In front of the other repositories, so its versions are the only
            // ones known for these packages
            $composer->getRepositoryManager()->prependRepository($this->bundledPackages->createRepository());
        }

        if (null !== $this->castorPluginLockFile) {
            // The composer.lock of the plugin locks the packages of its vendor/
            // directory, with its dev requirements: the tools of its
            // development, which do not run in Castor
            $package = $composer->getPackage();
            $package->setDevRequires([]);
            $package->setDevAutoload([]);

            $io = $this->getIO();
            $composer->setLocker(new Locker($io, new JsonFile($this->castorPluginLockFile, null, $io), $composer->getInstallationManager(), (string) file_get_contents(Factory::getComposerFile()), $composer->getLoop()->getProcessExecutor()));
        }

        if (null !== $this->selfPlugin) {
            // The repository of a plugin requires the plugin itself, from its own directory, so
            // that its tasks come from its autoload like in a project: nothing to write in castor.composer.json
            $name = $this->selfPlugin['name'];
            $package = $composer->getPackage();

            if (!isset($package->getRequires()[$name])) {
                $composer->getRepositoryManager()->prependRepository($composer->getRepositoryManager()->createRepository('path', ['url' => $this->selfPlugin['directory'], 'options' => ['symlink' => true]]));
                $package->setRequires([...$package->getRequires(), $name => new Link($package->getName(), $name, new VersionParser()->parseConstraints('*'), Link::TYPE_REQUIRE, '*@dev')]);
                $package->setStabilityFlags([...$package->getStabilityFlags(), $name => BasePackage::STABILITY_DEV]);
            }
        }

        $this->configured = $composer;

        return $composer;
    }

    protected function getDefaultCommands(): array
    {
        $commands = [];

        foreach (parent::getDefaultCommands() as $command) {
            if ($command instanceof SelfUpdateCommand) {
                continue;
            }

            // Composer::run() sets PHP_SELF to "castor composer", which is not
            // a script: %command.invocation% would print "php 'castor composer' list"
            $command->setHelp(str_replace('%command.invocation%', '%command.full_name%', $command->getHelp()));

            $commands[] = $command;
        }

        return $commands;
    }
}
