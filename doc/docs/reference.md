---
description: >
  Exhaustive list of built-in Castor functions, attributes, and environment
  variables supported.
---

# Castor reference

Here is a reference of all the functions and attributes provided by Castor.

## Functions

Castor provides the following built-in functions:

- [`app`](going-further/helpers/console-and-io.md#the-app-function)
- [`cache`](going-further/helpers/cache.md#the-cache-function)
- [`capture`](getting-started/run.md#the-capture-function)
- [`check`](going-further/helpers/assertion.md#the-check-function)
- [`context`](getting-started/context.md#the-context-function)
- [`decrypt_file_with_password`](going-further/helpers/crypto.md#the-decrypt_file_with_password-function)
- [`decrypt_with_password`](going-further/helpers/crypto.md#the-decrypt_with_password-function)
- [`dispatch`](going-further/extending-castor/events.md#dispatching-events)
- [`encrypt_file_with_password`](going-further/helpers/crypto.md#the-encrypt_file_with_password-function)
- [`encrypt_with_password`](going-further/helpers/crypto.md#the-encrypt_with_password-function)
- [`event_dispatcher`](going-further/extending-castor/events.md#dispatching-events)
- [`exit_code`](getting-started/run.md#the-exit_code-function)
- [`finder`](going-further/helpers/filesystem.md#the-finder-function)
- [`fingerprint`](going-further/helpers/fingerprint.md#the-fingerprint-function)
- [`fingerprint_exists`](going-further/helpers/fingerprint.md#the-fingerprint_exists-and-fingerprint_save-functions)
- [`fingerprint_save`](going-further/helpers/fingerprint.md#the-fingerprint_exists-and-fingerprint_save-functions)
- [`fs`](going-further/helpers/filesystem.md#the-fs-function)
- [`get_cache`](going-further/helpers/cache.md#the-get_cache-function)
- [`get_job`](going-further/helpers/jobs.md#running-a-function-in-a-job)
- [`guard_min_version`](going-further/helpers/version-check.md#the-guard_min_version-function)
- [`hasher`](going-further/helpers/fingerprint.md#the-hasher-function)
- [`http_client`](going-further/helpers/http-request.md#the-http_client-function)
- [`http_download`](going-further/helpers/http-request.md#the-http_download-function)
- [`http_request`](going-further/helpers/http-request.md#the-http_request-function)
- [`import`](getting-started/basic-usage.md#the-import-function)
- [`input`](going-further/helpers/console-and-io.md#the-input-function)
- [`io`](going-further/helpers/console-and-io.md#the-io-function)
- [`job`](going-further/helpers/jobs.md#running-a-function-in-a-job)
- [`llm_ask`](going-further/helpers/llm.md#the-llm_ask-function)
- [`llm_run`](going-further/helpers/llm.md#the-llm_run-function)
- [`load_dot_env`](going-further/interacting-with-castor/dot-env.md#the-load_dot_env-function)
- [`log`](going-further/interacting-with-castor/log.md#the-log-function)
- [`logger`](going-further/interacting-with-castor/log.md#the-logger-function)
- [`mount`](going-further/extending-castor/mount.md)
- [`notify`](going-further/helpers/notify.md#the-notify-function)
- [`open`](going-further/helpers/open.md)
- [`output`](going-further/helpers/console-and-io.md#the-output-function)
- [`parallel`](going-further/helpers/parallel.md#the-parallel-function)
- [`register_plugin`](going-further/extending-castor/plugins.md)
- [`run`](getting-started/run.md#the-run-function)
- [`run_php`](going-further/helpers/run-php.md)
- [`serve_php`](going-further/helpers/serve-php.md)
- [`slug`](going-further/helpers/slug.md)
- [`ssh_download`](going-further/helpers/ssh.md#the-ssh_download-function)
- [`ssh_run`](going-further/helpers/ssh.md#the-ssh_run-function)
- [`ssh_upload`](going-further/helpers/ssh.md#the-ssh_upload-function)
- [`task`](going-further/helpers/console-and-io.md#the-task-function)
- [`terminal`](going-further/helpers/console-and-io.md#the-terminal-function)
- [`variable`](getting-started/context.md#the-variable-function)
- [`wait_for`](going-further/helpers/wait-for.md#the-wait_for-function)
- [`wait_for_docker_container`](going-further/helpers/wait-for.md#the-wait_for_docker_container-function)
- [`wait_for_http_request`](going-further/helpers/wait-for.md#the-wait_for_http_request-function)
- [`wait_for_http_response`](going-further/helpers/wait-for.md#the-wait_for_http_response-function)
- [`wait_for_http_status`](going-further/helpers/wait-for.md#the-wait_for_http_status-function)
- [`wait_for_port`](going-further/helpers/wait-for.md#the-wait_for_port-function)
- [`wait_for_url`](going-further/helpers/wait-for.md#the-wait_for_url-function)
- [`watch`](going-further/helpers/watch.md)
- [`with`](going-further/interacting-with-castor/advanced-context.md#the-with-function)
- [`yaml_dump`](going-further/helpers/yaml.md)
- [`yaml_parse`](going-further/helpers/yaml.md)
- [`zip`](going-further/helpers/archive.md)
- [`zip_binary`](going-further/helpers/archive.md)
- [`zip_php`](going-further/helpers/archive.md)

## Vendor helpers

Some vendor helpers are also included natively in Castor:

- Functions from symfony/string:
    - [`u`](https://symfony.com/doc/current/string.html#method-reference)
    - [`b`](https://symfony.com/doc/current/string.html#method-reference)
    - [`s`](https://symfony.com/doc/current/string.html#method-reference)

- Functions from symfony/var-dumper:
    - [`dump`](https://symfony.com/doc/current/components/var_dumper.html#the-dump-function)
    - [`dd`](https://symfony.com/doc/current/components/var_dumper.html#the-dump-function)

## Attributes

Castor provides the following attributes to register tasks, listener, etc:

- [`AsArgsAfterOptionEnd`](getting-started/arguments.md#getting-argument-after-end-of-options)
- [`AsArgument`](getting-started/arguments.md#overriding-the-argument-name-and-description)
- [`AsContext`](getting-started/context.md#creating-a-new-context)
- [`AsContextGenerator`](going-further/interacting-with-castor/advanced-context.md#the-ascontextgenerator-attribute)
- [`AsListener`](going-further/extending-castor/events.md#registering-a-listener)
- [`AsOption`](getting-started/arguments.md#overriding-the-option-name-and-description)
- [`AsPathArgument`](getting-started/arguments.md#path-arguments-and-options)
- [`AsPathOption`](getting-started/arguments.md#path-arguments-and-options)
- [`AsRawTokens`](getting-started/arguments.md#arguments-without-configuration-nor-validation)
- [`AsSymfonyTask`](going-further/interacting-with-castor/symfony-task.md)
- [`AsTask`](getting-started/basic-usage.md)

## Environment variables

Castor supports the following environment variables:

- [`CASTOR_CACHE_DIR`](going-further/helpers/cache.md#cache-location-on-the-filesystem)
- [`CASTOR_CONTEXT`](getting-started/context.md#setting-a-default-context)
- [`CASTOR_DISABLE_AGENT_DETECTION`](going-further/helpers/version-check.md#ai-agent-context)
- [`CASTOR_DISABLE_VERSION_CHECK`](going-further/helpers/version-check.md#update-reminder)
- [`CASTOR_GENERATE_STUBS`](../installation/index.md#stubs)
- [`CASTOR_LLM`](going-further/helpers/llm.md#the-castor_llm-environment-variable)
- [`CASTOR_MEMORY_LIMIT`](going-further/helpers/run-php.md#script-requiring-more-memory)
  in context of running PHP script, and
  [`CASTOR_MEMORY_LIMIT`](getting-started/remote.md#more-memory) in context of
  remote execution
- [`CASTOR_NO_REMOTE`](going-further/extending-castor/remote-imports.md#preventing-remote-imports)
- [`CASTOR_STDIO_INHERITED`](getting-started/context.md#inheriting-the-standard-streams)
- [`CASTOR_USE_SECTION`](going-further/helpers/console-and-io.md#experimental-section-output) (deprecated)
