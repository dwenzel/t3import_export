..  _component:

==========
Components
==========

Import and export tasks are performed by the data transfer processor of
``cpsit/import-export-core``.

Each task has a data source and target and may request sub-tasks which will be
performed by components.

Currently the following types of components are implemented:

- :ref:`Initializers <components-initializer>`
- :ref:`PreProcessors <components-preprocessor>`
- :ref:`Converters <components-converter>`
- :ref:`PostProcessors <components-postprocessor>`
- :ref:`Finishers <components-finisher>`

The filters of the core (key ``filters`` of a task) skip records after the
pre-processors: ``filter.unchanged@1`` (see
:ref:`ID map and state components <persistence-idmap>`) and
``filter.not-empty@1`` (since core 0.9), which skips records in which one of
the configured fields is missing or has the value ``null``, ``''``, ``0``,
``'0'`` or ``[]``, see
`NotEmptyFilter <https://cps-it.github.io/import-export-core/Configuration/Components/Filters/NotEmptyFilter.html>`__
in the configuration reference of the core.

A set of standard components is included. You may write your own components and
include them by configuration (YAML).

There exist interfaces for each type of component. Your custom class **must**
implement one of them.

Please see :ref:`Overview <overview>` for the general application flow. A more
in-depth description of components can be found in the correspondent sections
linked above. There are references for single components too.

..  _component-identifiers:

Identifiers
===========

Components are referenced by a short identifier
(``<role>.<name>@<major version>``) in the key ``component``
(`#229 <https://github.com/dwenzel/t3import_export/issues/229>`__). A fully
qualified class name works as well, and ``class`` is a synonym of ``component``:

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.set-values@1
        config:
          values: { pid: 12 }
      20:
        # the same component by class name
        class: "CPSIT\\ImportExportCore\\Processor\\SetValuesPreProcessor"
        config:
          values: { hidden: 0 }

The examples of this documentation use identifiers. The adapters of the
extension have no identifier and are referenced by short name (e.g.
``DataSourceDB``), deprecated classes by class name, see below.

The command ``t3import-export:components`` lists the registered identifiers, see
:ref:`Listing the components <component-listing-the-components>`.

The components of ``cpsit/import-export-core`` have identifiers such as
``source.database@1``, ``processor.set-values@1`` or ``target.queue@1``; their
options are described in the
`configuration reference of the core <https://cps-it.github.io/import-export-core/Configuration/Components/index.html>`__.
The components of the extension:

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``initializer.delete-from-table@1``
        - ``Component\Initializer\DeleteFromTable``

    *   - ``initializer.insert-multiple@1``
        - ``Component\Initializer\InsertMultiple``

    *   - ``initializer.truncate-tables@1``
        - ``Component\Initializer\TruncateTables``

    *   - ``initializer.update-table@1``
        - ``Component\Initializer\UpdateTable``

    *   - ``processor.file-resource@1``
        - ``Component\PreProcessor\GenerateFileResource``

    *   - ``processor.upload-file@1``
        - ``Component\PreProcessor\GenerateUploadFile``

    *   - ``processor.lookup-db@1``
        - ``Component\PreProcessor\LookUpDB`` (deprecated, use
          ``processor.lookup@1``, see
          :ref:`Migration <components-preprocessors-look-up-db-core-lookup>`)

    *   - ``converter.domain-object@1``
        - ``Component\Converter\ArrayToDomainObject``

    *   - ``converter.xml-stream@1``
        - ``Component\Converter\ArrayToXMLStream``

    *   - ``post-processor.file-reference@1``
        - ``Component\PostProcessor\GenerateFileReference``

    *   - ``post-processor.recreate-slug@1``
        - ``Component\PostProcessor\RecreateSlug``

    *   - ``post-processor.set-hidden-properties@1``
        - ``Component\PostProcessor\SetHiddenProperties``

    *   - ``post-processor.l10n-parent@1``
        - ``Component\PostProcessor\SetL10nParent`` (deprecated, use
          ``processor.lookup@1``, see
          :ref:`Migration <components-postprocessors-setl10nparent-migration>`)

    *   - ``post-processor.translate-object@1``
        - ``Component\PostProcessor\TranslateObject``

    *   - ``finisher.clear-cache@1``
        - ``Component\Finisher\ClearCache``

    *   - ``finisher.download-file@1``
        - ``Component\Finisher\DownloadFileStream``

    *   - ``finisher.move-file@1``
        - ``Component\Finisher\MoveFile``

    *   - ``finisher.write-file@1``
        - ``Component\Finisher\WriteFile``

    *   - ``source.extbase-repository@1``
        - ``Persistence\DataSourceDynamicRepository``

    *   - ``target.extbase-repository@1``
        - ``Persistence\DataTargetRepository``

    *   - ``target.file-stream@1``
        - ``Persistence\DataTargetFileStream``

    *   - ``target.xml-stream@1``
        - ``Persistence\DataTargetXMLStream``

The classes are in the namespace ``CPSIT\T3importExport\``. Adapters on
components of the core (``DataSourceDB``, ``DataTargetDB``, ``DataSourceQueue``,
``DataTargetQueue``) and deprecated classes have no identifier. The adapters are
registered under their short class names (``DataSourceDB``, ``DataTargetDB``,
``DataSourceQueue``, ``DataTargetQueue``); reference them by these short names
or by class name. The short names also work when class names are not allowed
(extension setting ``allowClassNames``, see
:ref:`Components of other extensions <developer-components-extension-setting-allowclassnames>`).

The TYPO3 database adapters ``DataSourceDB`` and ``DataTargetDB`` are not the
same as the core components ``source.database@1`` and ``target.database@1``
(``DataSourceDBAL``, ``DataTargetDBAL``), which have other defaults and options:

- the default ``idField`` of ``DataTargetDBAL`` is ``id``, the one of
  ``DataTargetDB`` ``uid``;
- the core uses the connection ``default`` unless ``connection`` is set; the
  adapters use the connection of the table mapping of TYPO3;
- only the adapters accept the options of earlier versions (e.g. SQL strings in
  ``DataSourceDB``, ``unsetKeys`` and ``skip`` in ``DataTargetDB``), records
  with ``__identity``, and convert values to the types of their columns.

The identifiers of the extension have no vendor segment
(``<role>.<name>@<major>``). Such identifiers are coordinated with the core:
they are reserved for the core and for packages maintained together with it.

Own components get an identifier with the attribute ``#[AsComponent]`` of the
core. Other extensions and packages must use a vendor segment, e.g.
``#[AsComponent('processor.acme.my-processor@1')]``, so that their identifiers
do not collide with others. The attribute works for classes that are services of
the TYPO3 container with ``autoconfigure: true`` (the default in
``Services.yaml`` of most extensions); classes without the attribute get the tag
``import_export.component``. An identifier that is registered twice fails when
the container is built. See
:ref:`Components of other extensions <developer-components>` for the
registration, the identifier format and the versioning rule.

..  _component-listing-the-components:

Listing the components
======================

The command ``t3import-export:components`` lists the identifiers that are
registered in the component registry, with their role, the key of the role in a
task and the class:

..  code-block:: shell

    vendor/bin/typo3 t3import-export:components
    vendor/bin/typo3 t3import-export:components --role=finisher
    vendor/bin/typo3 t3import-export:components --format=json

- ``--role`` (``-r``): only the components of a role, by its prefix
  (``initializer``, ``source``, ``filter``, ``processor``, ``converter``,
  ``post-processor``, ``target``, ``finisher``) or its key in the task
  (``initializers``, ``preProcessors``, ...); can be repeated.
- ``--format`` (``-f``): ``table`` (default) or ``json``.

Names that are registered without the format of an identifier (short names) are
listed as well. Identifiers that are deprecated by ``#[AsComponent]`` are
marked, with the identifier to use instead. The default classes of the source
and target (used if a task names no component) are listed per role.

..  _component-disable-components:

Disable Components
==================

Any component can be disabled with the option ``disable`` in its ``config``,
including the components of ``cpsit/import-export-core``.
For the components of the core, the option is described in
`Disabling components <https://cps-it.github.io/import-export-core/Configuration/index.html#disabling-components>`__
in the configuration reference of the core.

Manually
--------

..  code-block:: yaml

    import:
      tasks:
        example:
          finishers:
            30:
              component: finisher.clear-cache@1
              config:
                disable: 1

``disable: 1`` and ``disable: true`` disable the finisher with key ``30``.

..  _component-by-message:

By Message
----------

..  code-block:: yaml

              config:
                disable:
                  if:
                    result:
                      hasMessage: '12345,9876'

Disables the component if the task result has a message with one of the IDs
``12345`` or ``9876``. Messages are added to the task result by components. For
instance the finisher ``ValidateXMLFinisher`` adds the message with the ID
``1508776068`` when the validation fails.

..  _component-by-expression:

By Expression
-------------

..  code-block:: yaml

              config:
                disable:
                  expression: "record['type'] == 'news'"

The expression is evaluated with the
`Symfony ExpressionLanguage <https://symfony.com/doc/current/reference/formats/expression_language.html>`__.
The component is disabled if the result is true. Variables:

- ``record``: the current record (array). Use ``??`` for fields that may be
  missing: ``(record['hidden'] ?? 0) == 1``
- ``result``: the task result or ``null``, e.g.
  ``result != null and result.hasMessageWithId(12345)``

An invalid expression throws an ``InvalidConfigurationException``.

Content objects (removed)
-------------------------

Content objects (``disable = TEXT``) are not supported any more since version
4.0 (`#75 <https://github.com/dwenzel/t3import_export/issues/75>`__). A
component with such a configuration throws an ``InvalidConfigurationException``
(code 1794781862). Use an expression instead.

..  toctree::
    :hidden:
    :titlesonly:

    Components/INITIALIZER
    Components/PREPROCESSOR
    Components/CONVERTER
    Components/POSTPROCESSOR
    Components/FINISHER
