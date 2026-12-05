..  _developer-components:

==============================
Components of other extensions
==============================

Other TYPO3 extensions and the packages of consuming applications can provide
their own components (pre-processors, sources, targets, finishers etc.). They
are registered under an identifier in the ``ComponentRegistry`` of
``cpsit/import-export-core`` when the container of TYPO3 is built, and tasks
reference them by this identifier
(`#230 <https://github.com/dwenzel/t3import_export/issues/230>`__).

The core documents how components are written and registered:
`Writing components <https://cps-it.github.io/import-export-core/Developer/Components.html>`__
(on the
`documentation site of the core <https://cps-it.github.io/import-export-core/>`__;
source in ``Documentation/Developer/Components.md`` of the package). This page
describes what is specific to TYPO3 and to this extension.

Writing a component
===================

A component implements the interface of its role, e.g.
``CPSIT\ImportExportCore\Pipeline\PreProcessorInterface``, and, with options,
``ConfigurableInterface`` with ``ConfigurableTrait``. The interfaces and rules
are described in the core documentation. The extension that provides the
component requires ``cpsit/t3import_export`` (which requires the core).

..  code-block:: php

    <?php

    declare(strict_types=1);

    namespace Acme\ImportExportComponents\Processor;

    use CPSIT\ImportExportCore\Attribute\AsComponent;
    use CPSIT\ImportExportCore\ConfigurableInterface;
    use CPSIT\ImportExportCore\ConfigurableTrait;
    use CPSIT\ImportExportCore\Pipeline\PreProcessorInterface;

    /**
     * Adds a prefix to the value of a field.
     */
    #[AsComponent('processor.acme.prefix@1')]
    final class PrefixPreProcessor implements PreProcessorInterface, ConfigurableInterface
    {
        use ConfigurableTrait;

        public function isConfigurationValid(array $configuration): bool
        {
            return isset($configuration['field']) && \is_string($configuration['field'])
                && \is_string($configuration['prefix'] ?? '');
        }

        public function process(array $record): array
        {
            $field = $this->configuration['field'];
            if (isset($record[$field]) && \is_string($record[$field])) {
                $record[$field] = ($this->configuration['prefix'] ?? '') . $record[$field];
            }

            return $record;
        }
    }

A task uses it by its identifier, in ``class`` or in its synonym ``component``:

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.acme.prefix@1
        config:
          field: title
          prefix: 'News: '

Registering a component
=======================

The extension registers the attribute ``#[AsComponent]`` of the core and the
compiler passes ``CoreComponentTagPass`` and ``ComponentPass`` for the whole
container (``Configuration/Services.php``). ``ComponentPass`` sees the services
of all extensions, so another extension only defines its components as services
in its own ``Configuration/Services.yaml`` (or ``Services.php``).

With the attribute
------------------

The class must be a service with ``autoconfigure: true``:

..  code-block:: yaml

    # Configuration/Services.yaml of the extension acme/import-export-components
    services:
      _defaults:
        autowire: true
        autoconfigure: true
        public: false

      Acme\ImportExportComponents\:
        resource: '../Classes/*'

      # Components: public and not shared, each task gets its own instance
      Acme\ImportExportComponents\Processor\:
        resource: '../Classes/Processor/*'
        public: true
        shared: false

Components are created by ``Typo3Instantiator``, which calls
``GeneralUtility::makeInstance()`` and clones the result. Define them

- ``public: true``, so that ``makeInstance()`` gets them from the container with
  their dependencies; a private service with constructor arguments cannot be
  created by ``makeInstance()``;
- ``shared: false``, so that every task starts from a new object. The clone is
  shallow: without ``shared: false``, all tasks would clone the same shared
  service, and objects in its properties (e.g. a cache or loaded data) would be
  shared between the tasks.

The attribute can be repeated, e.g. for ``@1`` and ``@2`` of a component. Its
arguments ``replace`` and ``deprecated`` are described below.

With the tag
------------

For a class without the attribute, e.g. of a package one does not own, add the
tag ``import_export.component`` to its service. The tag has the same attributes
as ``#[AsComponent]``: ``identifier`` (required), ``replace`` and
``deprecated``.

..  code-block:: yaml

    services:
      Acme\ImportExportComponents\Processor\SuffixPreProcessor:
        public: true
        shared: false
        tags:
          - name: import_export.component
            identifier: processor.acme.suffix@1

In ``Services.php``:

..  code-block:: php

    $services->set(SuffixPreProcessor::class)
        ->public()
        ->share(false)
        ->tag('import_export.component', ['identifier' => 'processor.acme.suffix@1']);

Do not add ``register()`` calls to the definition of the ``ComponentRegistry``
for identifiers; use the attribute or the tag.

Identifier format
=================

``<role>.<vendor>.<name>@<major>``, e.g. ``processor.acme.prefix@1``:

- ``<role>``: ``initializer``, ``source``, ``filter``, ``processor``
  (pre-processor), ``converter``, ``post-processor``, ``target`` or
  ``finisher``. The class must implement the interface of the role; the
  container build fails otherwise.
- ``<vendor>`` and ``<name>``: lowercase ASCII letters and digits, groups may be
  separated by single hyphens (``set-values``, ``l10n-parent``).
- ``<major>``: the major version of the configuration contract, an integer from
  1 without leading zeros. It is required.

The vendor segment is required for other extensions and packages. The form
without vendor (``<role>.<name>@<major>``) is reserved for the core and the
packages maintained with it, such as this extension (``processor.lookup-db@1``,
see :ref:`Components <component-identifiers>`). Choose a vendor that identifies
your organisation or package, so that the identifiers of different packages do
not collide.

Versioning
==========

The major version in the identifier changes with the options, not with the
version of the package:

- Adding an optional option that keeps the old behaviour keeps the identifier.
- Removing or renaming an option, or changing a default or the meaning of an
  option, needs a new identifier ``@<major + 1>``. Register it next to the old
  one, so that existing configurations keep working, and deprecate the old one
  with the identifier to use instead:

..  code-block:: php

    #[AsComponent('processor.acme.prefix@1', deprecated: 'processor.acme.prefix@2')]
    final class PrefixPreProcessor implements PreProcessorInterface, ConfigurableInterface
    {
        // ...
    }

    #[AsComponent('processor.acme.prefix@2')]
    final class PrefixPreProcessorV2 implements PreProcessorInterface, ConfigurableInterface
    {
        // ...
    }

A task that uses a deprecated identifier triggers an ``E_USER_DEPRECATED``
error, which TYPO3 writes to the deprecation log if it is enabled. Remove the
old identifier in a major release of the package.

To use an own class for an identifier of another package (e.g. a subclass of a
core component), set ``replace: true``, see
`Replacing a component <https://cps-it.github.io/import-export-core/Developer/Components.html#replacing-a-component>`__.
The replacement must accept all options of the replaced component.

Duplicate identifiers
=====================

If two classes are registered under the same identifier without ``replace``,
building the container fails with an ``InvalidArgumentException`` (code
1794230054) that names both classes and their services:

..  code-block:: text

    Component identifier "processor.acme.prefix@1" is registered by several classes:
    "Acme\TestComponents\PrefixPreProcessor" (service "Acme\TestComponents\PrefixPreProcessor"),
    "Acme\TestComponentsDuplicate\OtherPrefixPreProcessor" (service "Acme\TestComponentsDuplicate\OtherPrefixPreProcessor").
    Use the identifier of a single class, or set "replace: true" on the class that overrides the others.

TYPO3 builds the container when its cache is empty, e.g. after an extension was
installed or the caches were flushed. The error appears there, not when a task
runs. Two classes that replace the same identifier fail as well (1794230055).
The other checks of the container build (invalid identifier, wrong interface,
invalid ``replace`` or ``deprecated``) are listed in the core documentation
under
`Registering with an attribute <https://cps-it.github.io/import-export-core/Developer/Components.html#registering-with-an-attribute>`__,
together with the way an application decides between two packages that replace
the same identifier.

..  _developer-components-extension-setting-allowclassnames:

Extension setting ``allowClassNames``
=====================================

The extension setting ``allowClassNames`` (Admin Tools > Settings > Extension
Configuration, default on) decides whether tasks may reference components by
class name:

..  code-block:: php

    // config/system/additional.php
    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['t3import_export']['allowClassNames'] = '0';

It is passed to the ``ComponentRegistry`` of the core
(``new ComponentRegistry(allowClassNames: ...)``, created by
``Factory\ComponentRegistryFactory``). The setting is read when the registry is
created, so a change needs no rebuild of the container.

With the setting off, ``class`` and ``component`` accept only

- identifiers registered for the role, e.g. ``processor.set-values@1``,
  ``processor.lookup-db@1`` or ``processor.acme.prefix@1``;
- short names registered for the role (see below);
- no value: the default class of the role is used (``DataSourceDB`` for the
  source, ``DataTargetRepository`` for the target).

A class name fails with an ``InvalidConfigurationException`` (code 1794230048)
when the task is created; the message lists the identifiers and short names of
the role.

The setting only applies to the keys ``class`` and ``component``. It is a
hardening switch, not a security boundary:

- Options of components still take class names, e.g. ``targetClass`` of
  ``converter.domain-object@1``, ``converter.xml-stream@1`` (created with
  ``makeInstance()``, only checked with ``class_exists()``) and
  ``target.extbase-repository@1``, or the repository class of
  ``source.extbase-repository@1``.
- The registered components themselves are powerful: ``DataTargetDB`` and
  ``target.database@1`` write into any table, the initializers delete, update or
  truncate tables, ``finisher.write-file@1`` writes files, and SQL in options is
  used as it is.

Configurations must come from trusted sources with or without the setting (see
:ref:`Security Considerations <configuration-security-considerations>`).

Classes of the extension without identifier
-------------------------------------------

The adapters of the extension on components of the core have no identifier
(their options differ from the core components, and they are removed in 5.0).
They are registered under short names, which work with and without the setting:

..  list-table::
    :header-rows: 1

    *   - Short name
        - Role
        - Class

    *   - ``DataSourceDB``
        - source
        - ``CPSIT\T3importExport\Persistence\DataSourceDB``

    *   - ``DataSourceQueue``
        - source
        - ``CPSIT\T3importExport\Persistence\DataSourceQueue``

    *   - ``DataTargetDB``
        - target
        - ``CPSIT\T3importExport\Persistence\DataTargetDB``

    *   - ``DataTargetQueue``
        - target
        - ``CPSIT\T3importExport\Persistence\DataTargetQueue``

..  code-block:: yaml

    source:
      class: DataSourceDB
      config:
        table: pages

These short names are reserved for this extension; other extensions use
identifiers. Registering one of them for another class fails with an
``InvalidArgumentException`` (code 1794230042) when the registry is created,
i.e. when the first task is created, not when the container is built.
``DataSourceQueue`` and ``DataTargetQueue`` are the adapters of the extension,
not the components ``source.queue@1`` and ``target.queue@1`` of the core, which
have other options (see :ref:`Queue <persistence-queue>`).

The deprecated classes (``DataSourceCSV``, ``DataSourceXML``, ``DataTargetCSV``,
``DataSourceDummy`` and ``DataTargetDummy`` of the extension, the pre-processors
``ValidateXML`` and ``XMLMapper``, the finisher ``ValidateXML``) have neither an
identifier nor a short name and cannot be used with the setting off; use their
replacements in the core, which have identifiers, see
:ref:`Deprecations <deprecations>`.

Tests
=====

The functional test ``Tests/Functional/Factory/ComponentsOfOtherExtensionsTest``
loads the test extension
``Tests/Functional/Fixtures/Extensions/test_components``, which registers one
component with the attribute and one with the tag, and checks that building the
container fails with a second extension (``test_components_duplicate``) that
registers one of the identifiers again. ``ClassNamesNotAllowedTest`` runs with
``allowClassNames`` off.
