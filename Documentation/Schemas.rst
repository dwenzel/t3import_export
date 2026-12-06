..  _schemas:

====================================
JSON schemas and configuration check
====================================

The options (``config``) of the components are described by JSON schemas (draft
2020-12): those of the core components by ``cpsit/import-export-core``, those of
the components of the extension by the files in ``Resources/Private/Schema/``
(`#232 <https://github.com/dwenzel/t3import_export/issues/232>`__). The command
``t3import-export:config:validate`` checks the tasks against them.

The schemas follow the conventions of the core, see
`Schemas <https://github.com/CPS-IT/import-export-core/blob/main/Documentation/Configuration/Schemas.md>`__
in the documentation of the core.

Files
=====

..  list-table::
    :header-rows: 1

    *   - File
        - ``$id``
        - Content

    *   - ``common.v1.json``
        - ``urn:cpsit:t3import-export:common:v1``
        - shared definitions of the extension: values read as booleans or integers,
          IDs, SQL, class names, the options of the Extbase property mapping

    *   - ``components/<identifier>.base.json``
        - ``urn:cpsit:import-export:component:<identifier>.base``
        - base schema: the options of the component, open for further options

    *   - ``components/<identifier>.json``
        - ``urn:cpsit:import-export:component:<identifier>``
        - closed schema: the base schema and no other options
          (``unevaluatedProperties: false``)

There is a schema pair for each component of the extension with an identifier
(see :ref:`Components <component-identifiers>`). Definitions of the core, e.g.
table and column names and ``disable``, are referenced from
``urn:cpsit:import-export:common:v1``.

A schema describes the ``config`` map of a component, after all configuration
files are merged. Options at the top level set to ``~`` (``null``) count as not
set, as in the core. Nested options set to ``~`` are validated like any other
value and are errors where the schema expects another type, e.g.
``target: {name: a.xml, storage: ~}`` of ``finisher.write-file@1``, although
some components treat them as not set; remove such options instead. Use the
closed schema to check a configuration: an unknown option, e.g. a misspelled
one, is an error, although the components ignore unknown options. Nested maps
allow no other keys in both schemas.

``$id`` of the schemas
----------------------

The schemas of the extension use the ``$id``\ s of the core,
``urn:cpsit:import-export:component:<identifier>``. The identifiers of the
extension have no vendor segment and are coordinated with the core, so an
identifier names one component and one schema in both packages. The schema
registry of the core maps such files to their identifiers without further
registration (``ComponentSchemaRegistry::addDirectory()``). The schemas of the
core contain none of these ``$id``\ s (checked by a test). If a component of the
extension moves into the core, the core ships its schema and the extension
removes its own, so that each ``$id`` is defined once.

Other extensions and packages use identifiers with a vendor segment and
``$id``\ s of their own, which they map to their identifiers with
``addComponentSchema()`` or ``setComponentSchema()`` of the registry (see the
documentation of the core).

..  _schemas-deprecated-options:

Deprecated options
------------------

Options that a component accepts but that have no effect are marked with
``deprecated: true`` and are described as such, e.g. ``identifier`` of the table
initializers or ``siteId`` of ``post-processor.recreate-slug@1``. The closed
schemas accept them; editors may show them as deprecated.

What the schemas do not check
-----------------------------

Rules that need TYPO3 or the database are not part of the schemas, e.g. that a
class (``targetClass``, ``class``) or repository exists, that a storage or a
directory in it exists, or that a table exists. They are named in the
descriptions of the schemas and checked by the components when the task is
created or run.

In some places the schemas are stricter than the components:

- ``where`` of ``initializer.delete-from-table@1`` must not be empty; the
  component accepts ``''``, which deletes all rows.
- ``flush`` of the stream targets accepts only ``true``, ``1`` and ``'1'``; the
  components flush if the option is set at all, also with ``false``.
- Options read as booleans accept ``true``, ``false``, ``1``, ``0``, ``'1'`` and
  ``'0'``; the components also accept other values, e.g. ``'true'`` or ``'yes'``
  (read as true).
- ``types`` of ``initializer.update-table@1`` accepts only ``int``, ``bool`` and
  ``null``; the component binds other values as strings.
- The names in ``constraints`` of ``source.extbase-repository@1`` are accepted
  in lower case, upper case (``AND``, ``OR``, ``NOT``) or camel case
  (``greaterThan``); the component compares them without case, e.g. also
  ``Equals``.
- ``children.<property>: ~`` of ``post-processor.set-hidden-properties@1`` is an
  error; the component ignores it.
- Keys that the components ignore in nested maps are errors, e.g.
  ``parameterType`` in ``select.where.AND`` of ``processor.lookup-db@1``.
- IDs that the components split with ``GeneralUtility::intExplode()`` must be
  strings: ``pages`` of ``finisher.clear-cache@1`` and ``storagePids`` of
  ``source.extbase-repository@1``, e.g. ``pages: '5'``. An integer fails in the
  component with a ``TypeError``. Values of ``rootAttributes`` of
  ``target.xml-stream@1`` must be strings as well.

Schema registry
===============

The extension defines the ``ComponentSchemaRegistry`` of the core as a public
service with the schemas of the core and of the extension. It does not need
``opis/json-schema``. Other extensions add their schemas to its definition in
their ``Configuration/Services.php``, which TYPO3 loads after the one of
t3import_export if they depend on it:

..  code-block:: php

    use CPSIT\ImportExportCore\Schema\ComponentSchemaRegistry;

    return static function (ContainerConfigurator $configurator, ContainerBuilder $containerBuilder): void {
        $containerBuilder->getDefinition(ComponentSchemaRegistry::class)
            ->addMethodCall('addFile', [__DIR__ . '/../Resources/Private/Schema/common.json'])
            ->addMethodCall('addComponentSchema', ['processor.acme.prefix@1', __DIR__ . '/../Resources/Private/Schema/processor.acme.prefix@1.json']);
    };

The configurations are not validated against the schemas when tasks are created:
the validation at runtime of the core is opt-in and is not enabled by the
extension. Use the command below to check the configuration.

Command ``t3import-export:config:validate``
===========================================

The command checks the ``config`` of each component of the import and export
tasks against the closed schema of its identifier. It requires
``opis/json-schema``:

..  code-block:: bash

    composer require opis/json-schema
    vendor/bin/typo3 t3import-export:config:validate

The tasks are those of the configured directories
(``yamlConfigurationDirectories``, see
:ref:`YAML configuration <yaml-configuration-configuring-the-directories>`),
merged as when the tasks are run.

..  list-table::
    :header-rows: 1

    *   - Option
        - Description

    *   - ``--yaml-config``, ``-y``
        - YAML file merged over the loaded configuration, as with the import and
          export commands; can be repeated

    *   - ``--task``, ``-t``
        - only the task with this identifier (import and export); can be repeated.
          An identifier without task is an error

    *   - ``-v``
        - also lists the components without errors

For each component, the class is resolved as when the task is created
(identifier, class name, or the default class of the role). The schema is looked
up by the identifier in ``class`` or ``component``, or else by the identifier of
the class. The output lists per component:

- ``[ERROR]``: a violation of the schema, with the path of the option, or an
  error of the task (no ``source``, unknown identifier, missing class, ``class``
  and ``component`` both set).
- ``[NOT CHECKED]``: a component without identifier, e.g. ``DataSourceDB``,
  ``DataTargetDB`` or a component of another package, or an identifier without
  schema.
- ``[NOTICE]``: a component referenced by class name or short name, with the
  identifier to use instead; a deprecated name.

..  code-block:: text

    [ERROR] import.tasks.news.preProcessors.10 (processor.set-values@1): config: Unknown option: "valuez"
    [NOTICE] import.tasks.news.finishers.10 (CPSIT\T3importExport\Component\Finisher\ClearCache, finisher.clear-cache@1): Referenced by class name; the identifier is "finisher.clear-cache@1".
    [NOT CHECKED] export.tasks.feed.target (CPSIT\T3importExport\Persistence\DataTargetDB): The class "CPSIT\T3importExport\Persistence\DataTargetDB" has no identifier.

     [ERROR] Checked 6 components in 2 tasks: 1 error, 1 component not checked, 1
             notice.

Exit codes: ``0`` if no errors were found, ``1`` with errors (also for an
identifier of ``--task`` without task, if other tasks were checked), ``2`` if
nothing was checked: no tasks found (none of the identifiers of ``--task``), no
``opis/json-schema``, or a file of ``--yaml-config`` that cannot be loaded.

The command does not check the keys of a task or of a component entry, e.g. a
misspelled ``confg:`` or ``preProcesors:``; their content is not checked then.

The command checks the schemas only. Rules of the components that the schemas do
not express are checked when the task is created, e.g. with
``t3import-export:import-task`` on a test system.

Editors
=======

The schemas use ``$ref`` across files with URN identifiers, which editors do not
resolve. Bundled schemas for editors are planned in the core
(`core #184 <https://github.com/CPS-IT/import-export-core/issues/184>`__).
