---
description: >
  Learn how to use the tasks and listeners of a Castor plugin with
  `register_plugin()`, and how to write a plugin.
---

# Plugins

A plugin is a Composer package giving tasks and listeners to the projects using
it. Requiring a package in `castor.composer.json` (see
[remote packages](remote-imports.md)) only gives its functions and classes:
its tasks and listeners are exposed once you register it.

## Using a plugin

Require the package, then register it in your `castor.php` file with the
`register_plugin()` function:

```bash
castor composer require vendor/package
```

```php
use function Castor\register_plugin;

register_plugin('vendor/package');
```

When the package is a plugin, `castor composer require` offers to add this call
to your `castor.php` file for you. When it cannot (no `castor.php` file, no
interaction, or code it cannot change safely), it prints the lines to add.
`castor composer remove` does not remove the call: remove it yourself.

`register_plugin()` exposes the tasks and the listeners of the files the plugin
autoloads. The `castor.php` file of the plugin and its contexts are the ones of
its own repository, to work on it: they are not loaded.

> [!NOTE]
> `register_plugin()` takes the name of the package, without `composer://`. The
> package must be required, in the `castor.composer.json` file of the project or
> of a [mounted directory](mount.md): Castor stops with an error otherwise.
> Registering a plugin again does nothing.

### Working directory

The tasks of a plugin run in the working directory of the context, like your
own tasks. Unlike with [`mount()`](mount.md), they do not run in the directory
of the package, which lives in `.castor/vendor/`: a plugin knows that it is a
package, and uses `__DIR__` to reach its own files.

### Disabling plugins

With the `--no-remote` option, or the `CASTOR_NO_REMOTE` environment variable,
the remote packages are neither installed nor loaded, and `register_plugin()`
does nothing (see [preventing remote imports](remote-imports.md#preventing-remote-imports)).

## Writing a plugin

A plugin is a Composer package like any other: declare its functions, its
classes, and the files of its tasks and listeners in the `autoload` section of
its `composer.json` file. It does not need a `castor.php` file.

```json
{
    "name": "vendor/package",
    "type": "castor-plugin",
    "autoload": {
        "psr-4": {
            "Vendor\\Package\\": "src/"
        },
        "files": [
            "src/functions.php"
        ]
    }
}
```

What the package autoloads is what it exposes: keep the tasks you use to work
on the plugin in its `castor.php` file, or in the files it imports.

> [!NOTE]
> The functions and the classes of the package are available as soon as a
> project requires it, even without registering it: a function with the
> `AsTask` attribute is just a function until then.

A project importing the package with `import('composer://vendor/package')`
instead also gets the tasks, contexts and listeners of the files it autoloads.
When they are meant to be there as soon as the package is required, set
`extra.castor.expose-without-import` to `true` in its `composer.json` file.
Projects requiring it can then no longer leave them out.

```json
{
    "extra": {
        "castor": {
            "expose-without-import": true
        }
    }
}
```

### The `castor-plugin` type

The `castor-plugin` type is for the repository of the plugin, where you run its
tasks while working on it: when there is no `castor.composer.json` file, Castor
uses the `composer.json` file of a package of this type instead. It installs the
packages of its `require` section in `.castor/vendor/`, locks them in a
`castor.composer.lock` file, and autoloads the files of the package from there,
as in a project requiring it. `castor composer` works on this file too.

`castor composer require` also uses this type to know that a package is a
plugin, and offer to register it.

Its `require-dev` section is left out: the tools you use to work on the package
run from the usual `vendor/` directory, locked by its `composer.lock` file.
