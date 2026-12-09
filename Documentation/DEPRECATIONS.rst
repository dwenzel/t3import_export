..  _deprecations:

============
Deprecations
============

TypoScript configuration and rendering content with TypoScript were deprecated
in version 3.1 and are removed in version 4.0 (together with support for TYPO3
13). Reasons and plan:
`#75 <https://github.com/dwenzel/t3import_export/issues/75>`__.

Deprecated features write a message to the TYPO3 deprecation log (each message
once per request). Enable the log in the Install Tool (Settings > Configuration
Presets > Debug, or
``$GLOBALS['TYPO3_CONF_VARS']['LOG']['TYPO3']['CMS']['deprecations']``).

Unreleased
==========

..  _deprecations-yaml-config-option:

Option ``--yaml-config``
------------------------

The option ``--yaml-config`` of ``import-set``, ``export-set``, ``export-task``
and ``config:validate`` loads only local files inside the configured
directories (``yamlConfigurationDirectories``) or their subdirectories, and is
only allowed when the command is run directly on the command line, see
:ref:`Loading YAML configuration <configuration-yaml-config-option>`.

Migration:

- Move a file that is loaded with ``--yaml-config`` into a configured directory.
  Use a subdirectory if the file should only be loaded on demand: files of
  subdirectories are not loaded while the extension boots.
- Scheduler tasks of the type **Execute console commands** with
  ``--yaml-config`` fail. Put the tasks and sets into a configured directory and
  remove the option from the scheduler task.
- ``loadYamlConfiguration()`` of ``TransferCommandTrait`` loads only files inside
  the configured directories.

..  _deprecations-download-file-stream:

Files sent by ``DownloadFileStream``
------------------------------------

``DownloadFileStream`` sends only temporary files of the export: regular files
in ``transient/t3import_export/`` of the var directory, as written by
``DataTargetFileStream`` and ``DataTargetXMLStream``. The file is deleted after
it was sent, also if the download is aborted.

- An existing file in another directory is not sent: the finisher throws an
  ``InvalidArgumentException`` (code 1797200301).
- If the headers of the response were already sent, it throws a
  ``RuntimeException`` (code 1797200302).
- Output buffers are removed before the file is sent; the response has the
  header ``X-Content-Type-Options: nosniff``.

Migration: the result info of a task is a temporary file of the export target
in the default configuration, so no change is needed. Code that sets another
file as result info for ``DownloadFileStream`` must write the file into
``TemporaryFileDirectory::getPath()`` (class
``CPSIT\T3importExport\Resource\TemporaryFileDirectory``); the file is deleted
after the download.

..  _deprecations-xml-stream-output-outside-of-the-command-line:

Output of ``DataTargetXMLStream`` outside of the command line
-------------------------------------------------------------

Without ``output: file``, ``DataTargetXMLStream`` writes the XML outside of the
command line (backend modules, scheduler module) into a temporary file, as with
``output: file``, and no longer into the response. On the command line, the XML
is written to the standard output as before.

Migration: add the finisher ``DownloadFileStream`` (``finisher.download-file@1``)
as last finisher to send the file to the browser, see
:ref:`DownloadFileStream <components-finishers-downloadfilestream>`.

Changed in 4.6
==============

..  _deprecations-changes-of-cpsitimport-export-core-012:

Changes of ``cpsit/import-export-core`` 0.12
--------------------------------------------

The extension requires ``cpsit/import-export-core`` ^0.12. The release has a
breaking change of the interfaces of the targets, see its
`UPGRADE.md <https://github.com/CPS-IT/import-export-core/blob/0.12.0/UPGRADE.md#0120>`__
(`core #232 <https://github.com/CPS-IT/import-export-core/issues/232>`__,
`#290 <https://github.com/dwenzel/t3import_export/issues/290>`__).

- **Records are identified by position.**
  ``IdentifyingTargetInterface::getTargetId()`` and
  ``ReportsRejectedRecordsInterface::isRejected()`` of the core get a second
  parameter ``int $position``: the 0-based index of the ``persist()`` call
  that received the record, counting also calls that returned ``false``.
  ``DataTargetDB`` and ``DataTargetDBAL`` identify the records they wrote by
  this position, no longer by the record value. Equal records of one batch,
  e.g. two new records after ``processor.target-id@1`` removed
  ``__identity``, now get the IDs of their own rows in the ID map; before, all
  got the ID of the first one. A record skipped by ``skip`` of
  ``DataTargetDB`` counts for the positions as well.
- **Message of the exception 1794700024 changed.** ``getTargetId()`` of
  ``DataTargetDB`` and ``DataTargetDBAL`` throws the following message for a
  position without written record:
  ``The record at position %d was not written in the current batch.``

Who is affected: code that calls ``getTargetId()`` of ``DataTargetDB`` or
another target itself, classes that extend ``DataTargetDB`` and override
``getTargetId()`` or ``persist()``, classes that extend ``DataTargetDB`` or
``DataTargetDBAL`` and use their protected state (``$written`` changed from a
list of ``[record, id]`` to IDs by position, the new ``$position``, a new
batch starts in ``persist()``), classes that override the deprecated
``DataTargetDB::changeUidWithFallback()`` (it stores the ID at the current
position), own targets that implement one of the two
interfaces, subclasses of ``DataTransferProcessor`` of the core that override
or call ``recordMapping()`` or ``countAcceptedRecords()``, and code that
checks the message of the exception 1794700024. Tasks configured in YAML need
no change.

Migration:

- Pass the position: ``$target->getTargetId($record, $position)``, e.g. ``0``
  for the first record after ``flushBatch()``.
- Overrides of ``DataTargetDB::getTargetId()`` take ``int $position`` and pass
  it to the parent. An override of ``persist()`` should call the parent for
  every record, also for records it does not write: the parent counts the
  call.
- Own targets store the results by position, as described in the UPGRADE
  notes of the core. A task run from a listener of ``BatchProcessed`` must not
  use the target instance of the outer task.

Changed in 4.5
==============

..  _deprecations-changes-of-cpsitimport-export-core-011:

Changes of ``cpsit/import-export-core`` 0.11
--------------------------------------------

The extension requires ``cpsit/import-export-core`` ^0.11. The release of the
core has no breaking changes, see its
`changelog <https://github.com/CPS-IT/import-export-core/blob/main/CHANGELOG.md>`__.
It extends the pre-processor ``processor.lookup@1``, which can be used in tasks:
conditions with prefixes and further operators (including ``in`` with
``keepOrder``), ``filter`` with OR groups and dates relative to the current
time, columns written to free fields, lists of rows (``multiple``) and
``onMissing: remove``. Migration: none.

..  _deprecations-lookupdb-and-setl10nparent:

``LookUpDB`` and ``SetL10nParent``
----------------------------------

The pre-processor ``LookUpDB`` (``processor.lookup-db@1``) and the
post-processor ``SetL10nParent`` (``post-processor.l10n-parent@1``) are
deprecated in favour of the pre-processor ``processor.lookup@1`` of the core
(`#235 <https://github.com/dwenzel/t3import_export/issues/235>`__). They write a
message to the deprecation log, work as before through 4.x and will be removed
in 5.0. Their identifiers are marked as deprecated: if a task references them
by identifier, the core writes a second message (``Component
"processor.lookup-db@1" is deprecated, use "processor.lookup@1" instead.``),
``t3import-export:components`` lists them as deprecated and
``t3import-export:config:validate`` reports a notice.

..  list-table::
    :header-rows: 1

    *   - Deprecated
        - Replacement

    *   - ``Component\PreProcessor\LookUpDB``
        - ``CPSIT\ImportExportCore\Dbal\LookupPreProcessor``
          (``processor.lookup@1``)

    *   - ``Component\PostProcessor\SetL10nParent``
        - ``CPSIT\ImportExportCore\Dbal\LookupPreProcessor``
          (``processor.lookup@1``), as pre-processor

Who is affected: tasks that use one of the two components.

Migration: replace the component by ``processor.lookup@1``, see
:ref:`Migration to the core lookup <components-preprocessors-look-up-db-core-lookup>`
for ``LookUpDB`` and
:ref:`Migration to the core lookup <components-postprocessors-setl10nparent-migration>`
for ``SetL10nParent``. Things to check:

- The core lookup does not read the table mapping of TYPO3: set
  ``connection`` for a table on another connection than ``Default``.
- The core lookup applies no restrictions of TYPO3. ``SetL10nParent`` applied
  the default restrictions (deleted, hidden, start and end time); write them
  in ``values`` and ``filter``.
- ``LookUpDB`` removes ``targetField`` if no row is found; use
  ``onMissing: remove``.

Some configurations have no equivalent in the core yet and can keep using the
deprecated components until 5.0:

- ``LookUpDB``: joins, ``groupBy``, SQL in ``fields`` and ``orderBy``,
  ``childRecords``, ``OR`` with values of the record.
- ``SetL10nParent``: field names and restrictions from the TCA, the role as
  post-processor on converted records.

Changed in 4.4
==============

..  _deprecations-changes-of-cpsitimport-export-core-010:

Changes of ``cpsit/import-export-core`` 0.10
--------------------------------------------

The extension requires ``cpsit/import-export-core`` ^0.10. The core describes
all changes in its
`UPGRADE.md <https://github.com/CPS-IT/import-export-core/blob/main/UPGRADE.md#0100>`__.
Changes that concern tasks and code of the extension:

- **Items of rejected records are marked as failed**
  (`core #218 <https://github.com/CPS-IT/import-export-core/issues/218>`__). If
  the target of a task with ``DataSourceQueue`` implements
  ``ReportsRejectedRecordsInterface`` of the core, the queue items of the
  records it rejected are marked as failed instead of finished. The targets of
  the extension and of the core do not implement the interface, so tasks with
  them are not affected.
- **Lookups pass values with the type of their column**
  (`core #226 <https://github.com/CPS-IT/import-export-core/issues/226>`__).
  ``processor.lookup@1`` and ``processor.relation-list@1`` pass a value of
  digits as string for string, text, enum, binary and blob columns, so on MySQL
  and MariaDB ``'42'`` no longer matches ``'042'``. Integer columns are
  compared as before.

Migration: none, unless a lookup relied on the numeric comparison of a string
column.

..  _deprecations-queue-sources-in-the-transferservice:

Queue sources in ``TransferService``
------------------------------------

``TransferService`` (commands and backend modules) no longer reads the records
of tasks in advance whose source implements ``BatchCompletableSourceInterface``
of the core, e.g. ``DataSourceQueue``
(`#274 <https://github.com/dwenzel/t3import_export/issues/274>`__). The
processor of the core reads them while it processes the task and marks the
items of each batch as finished once the batch was written. Before, all items
of a failed task were marked as failed, also those of batches already written.
The records of other sources are still read before the first task of a set
writes.

This also means: if an earlier task of a set fails, or the initializer of the
queue task throws, the items of the queue task are not claimed and stay new;
before, they were claimed in advance and marked as failed. If reading another
source of the set fails, queue items no longer stay in processing. Batch-wise
finishing only matters if ``limit`` of the queue source is larger than the batch
size of the processor (100 records by default; the default ``limit`` is 10).

Who is affected: sets in which a task writes into a queue that a later task of
the same set reads with ``DataSourceQueue``. The later task now also reads the
items written in the same run; before, it read them only in the next run. A dry
run (``TransferService::run($tasks, true)``) no longer reads queue sources, so
it claims no items; before, they stayed in processing until they were released
with ``queue:release``.

Migration: none needed. To read only the items written by earlier runs, put the
reading task before the writing task in the set.

Changed in 4.2
==============

..  _deprecations-maxitems-of-the-property-mapping:

``maxItems`` of the property mapping
------------------------------------

``children.maxItems`` of the property mapping (``ArrayToDomainObject``,
``PropertyMappingConfigurationBuilder``) configures the children with the
indexes 0 to ``maxItems``, i.e. ``maxItems`` + 1 children, not ``maxItems`` as
described before
(`#228 <https://github.com/dwenzel/t3import_export/issues/228>`__). Children
after them get an empty mapping configuration, so children with properties fail
with an exception of the property mapper.

4.x keeps this behaviour. 5.0 will configure exactly ``maxItems`` children
(`#238 <https://github.com/dwenzel/t3import_export/issues/238>`__).
``ArrayToDomainObject`` writes a deprecation message if a record has a child at
index ``maxItems`` with properties, the only case that changes. Children given
as a uid or only with ``__identity`` are mapped the same way in 5.0, and
properties not listed in ``allowProperties`` are not configured by the builder
at all.

Who is affected: tasks whose records have a child at index ``maxItems`` (i.e.
more than ``maxItems`` children) with properties, of a property with
``children.maxItems`` that is listed in ``allowProperties``.

Migration: set ``maxItems`` to the highest number of children a record has, e.g.
``maxItems: 6`` for six children. The value works in 4.x (one child more is
configured than needed) and in 5.0. Check imports whose records have more than
``maxItems`` children with properties.

..  _deprecations-property-mapping-of-arraytoxmlstream:

Property mapping of ``ArrayToXMLStream``
----------------------------------------

``ArrayToXMLStream`` does not use the property mapper of Extbase. The methods
and properties for it are deprecated since 4.2 and will be removed in 5.0
(`#240 <https://github.com/dwenzel/t3import_export/issues/240>`__). Only code
that extends ``ArrayToXMLStream`` or calls these methods is affected; tasks are
not.

..  list-table::
    :header-rows: 1

    *   - Deprecated
        - Migration

    *   - ``getMappingConfiguration()`` (writes to the deprecation log),
          ``getDefaultMappingConfiguration()``
        - Do not call them; build a ``PropertyMappingConfiguration`` with
          ``PropertyMappingConfigurationBuilder`` if needed

    *   - ``injectPropertyMapper()``,
          ``injectPropertyMappingConfigurationBuilder()``
        - Inject the services in the subclass

    *   - Properties ``$propertyMapper``, ``$propertyMappingConfiguration``,
          ``$propertyMappingConfigurationBuilder``
        - Declare them in the subclass

The container still calls the two ``inject*`` methods until 5.0, therefore they
do not write to the deprecation log.

Changed in 4.1
==============

..  _deprecations-changes-of-cpsitimport-export-core-08:

Changes of ``cpsit/import-export-core`` 0.8
-------------------------------------------

The extension requires ``cpsit/import-export-core`` ^0.8 and
``symfony/expression-language`` ^7.2. The core describes all changes in its
`UPGRADE.md <https://github.com/CPS-IT/import-export-core/blob/main/UPGRADE.md#080>`__.
Changes that concern tasks and code of the extension:

- **Records that the target did not write count as skipped**
  (`core #144 <https://github.com/CPS-IT/import-export-core/issues/144>`__). If
  ``persist()`` returns ``false``, the record is counted as skipped, not as
  persisted, is not collected in the result and gets no ID mapping. This changes
  the counts of tasks, e.g. the number of imported records shown by the backend
  module and the records returned by ``TransferService::run()``:

  - ``DataTargetQueue``: records already in the queue (without ``allowUpdate``)
    and records without a scalar field ``data``
    (`#248 <https://github.com/dwenzel/t3import_export/issues/248>`__). Records
    set back to new with ``allowUpdate`` count as persisted.
  - ``DataTargetDB``: records skipped by ``skip``. With an ID map, such a record
    no longer fails the task with the ``LogicException`` 1796600002.
  - Targets of other packages that return ``false`` with another meaning have to
    return ``true`` for records they wrote.

- A finisher returning ``false`` fails the task
  (`core #168 <https://github.com/CPS-IT/import-export-core/issues/168>`__). The
  finishers of the extension (legacy ``FinisherInterface``) returned ``false``
  in normal operation. They return ``true`` now, so that tasks keep succeeding
  as before:

  - ``DownloadFileStream`` always returned ``false``; now ``true``.
  - ``WriteFile`` returned ``false`` if the result has no file info (nothing to
    write).
  - ``MoveFile`` returned ``false`` if the source file does not exist; it still
    logs the error 1509023738.
  - ``ValidateXML`` (deprecated) returned ``false`` if the file cannot be
    loaded; it still logs the error 1508914547.

  Own finishers that return ``false`` for "nothing to do" have to return
  ``true``; throw an exception to fail the task.

- ``DataTargetDBAL`` has the modes ``upsert`` and ``update-only``
  (`core #132 <https://github.com/CPS-IT/import-export-core/issues/132>`__).
  ``DataTargetDB`` accepts ``mode: update-only`` and ``targetIdField`` of the
  core, see :ref:`DataTargetDB <persistence-datatargetdb>`. Other values of
  ``mode``, which never had an effect (e.g. ``mode: insert`` in old examples),
  are ignored as before and write a message to the deprecation log; remove them.
  The core alone rejects such values since 0.8. ``DataTargetDB::persist()``
  returns ``false`` for records it did not write in mode ``update-only``.
  Subclasses of ``DataTargetDB`` get the members of ``LoggingTrait`` of the core
  and an ``isDisabled()`` that calls the one of the core.

- **Component names that look like identifiers**
  (`core #132 <https://github.com/CPS-IT/import-export-core/issues/132>`__).
  Values of ``class`` that contain ``@`` or start with a role prefix and a dot
  (e.g. ``processor.mapping``) are read as component identifiers. An unknown
  identifier fails with the codes 1794230045 to 1794230047 instead of
  1794230004. Fully qualified class names are not affected. The key
  ``component`` of a component configuration is a synonym of ``class``; setting
  both fails (1794230049).

- **Queue**
  (`core #166 <https://github.com/CPS-IT/import-export-core/issues/166>`__,
  `#172 <https://github.com/CPS-IT/import-export-core/issues/172>`__). The
  processor no longer calls ``fail()`` on a target or source that already
  committed. ``DataTargetDB`` and ``DataSourceQueue`` need no change. A failed
  run releases queue items that it claimed but did not read; the repository of
  the extension supports this and is also registered as
  ``ClaimAwareQueueRepositoryInterface`` and
  ``ClaimReleasingQueueRepositoryInterface``. Tasks run by ``TransferService``
  read all records in advance, so their claimed items are marked as failed, as
  before (until 4.3; queue sources are not read in advance since 4.4, see
  :ref:`Queue sources in TransferService <deprecations-queue-sources-in-the-transferservice>`).

- **Pre-processors and sources of the core**: ``StringToTimePreProcessor`` keeps
  the timestamp ``0``, ``DataSourceCSV`` with ``strict: true`` fails for
  duplicate column names, ``ImplodeArrayPreProcessor`` drops nested arrays, and
  ``RelationListPreProcessor`` rejects a ``where`` condition on ``localField``.
  See the core UPGRADE.md for the migration.

- The services of the core are loaded without ``Schema/``: component
  configurations are not validated against the JSON schemas of the core when
  tasks are created, which needs ``opis/json-schema``. The schema registry is a
  service; the command ``t3import-export:config:validate`` checks the
  configuration on demand, see :ref:`Schemas <schemas>`.

..  _deprecations-options-without-effect:

Options without effect
----------------------

The components accept these options, but they have no effect. The JSON schemas
of the components mark them as deprecated (``deprecated: true``, see
:ref:`Schemas <schemas-deprecated-options>`); the components do not write to the
deprecation log. Remove them from the configuration.

..  list-table::
    :header-rows: 1

    *   - Component
        - Options

    *   - ``DeleteFromTable``, ``InsertMultiple``, ``TruncateTables``,
          ``UpdateTable``
        - ``identifier`` (the connection of the table mapping is used)

    *   - ``RecreateSlug``
        - ``siteId`` (the site is determined by the ``pid`` of the record)

    *   - ``TranslateObject``
        - ``mapping``

    *   - ``ArrayToXMLStream``
        - ``fields``, ``allowProperties``, ``allowAllProperties``, ``properties``,
          ``typeConverter``

..  _deprecations-removed-in-40:

Removed in 4.0
==============

..  _deprecations-typoscript-configuration:

TypoScript configuration
------------------------

Tasks and sets are read from YAML files only. The TypoScript configuration
(``module.tx_t3importexport.settings``) is not read any more
(`#75 <https://github.com/dwenzel/t3import_export/issues/75>`__).

..  list-table::
    :header-rows: 1

    *   - Removed
        - Replacement

    *   - Tasks and sets in TypoScript
          (``module.tx_t3importexport.settings.import`` and ``.export``)
        - YAML files in the configured directories, see
          :ref:`YAML configuration <yaml-configuration>`. Convert them with
          ``t3import-export:convert-typoscript``, see
          :ref:`Migration <deprecations-migration>`.

    *   - Notice about tasks and sets from TypoScript in the backend modules
        - none

    *   - ``module.tx_t3importexport.settings.debug`` (debug output in the backend
          modules)
        - none

    *   - ``ext_typoscript_setup.typoscript`` (template paths of the backend
          modules)
        - none, the default paths of the extension are used

    *   - Static template "Import Export: Examples" and the TypoScript examples in
          ``Resources/Public/Examples/TypoScript/``
        - the YAML examples in ``Resources/Public/Examples/Yaml/``

    *   - ``Domain\Factory\TransferSetFactory::withSettings()``
        - none; the tasks of a set are looked up in the YAML configuration

    *   - ``BaseController::mergeYamlConfiguration()``,
          ``getTypoScriptIdentifiers()``, ``getTransferSetFactory()`` and the
          property ``$typoScriptIdentifiers``
        - ``BaseController::getConfiguration()`` returns the tasks and sets of the
          module from YAML

    *   - Tasks and sets in ``$this->settings`` of the controllers
        - the property ``$configuration`` (tasks and sets of the module from YAML);
          ``$this->settings`` holds only what Extbase reads from TypoScript and no
          tasks or sets

    *   - Template variable ``{settings}`` in the index templates of the backend
          modules (not assigned any more)
        - ``{tasks}`` and ``{sets}``

The task and set actions of the backend modules redirect to the list with an
error message if the identifier is not configured (before: a PHP warning for
tasks, an empty run for sets).

The command ``t3import-export:convert-typoscript`` stays: it reads TypoScript
files, not the configuration of the site, and helps with the migration.

..  _deprecations-rendering-content-with-typoscript:

Rendering content with TypoScript
---------------------------------

Rendering content with TypoScript needs the TypoScriptFrontendController, which
TYPO3 14 removed. These features are removed:

..  list-table::
    :header-rows: 1

    *   - Removed
        - Replacement

    *   - Pre-processor ``RenderContent``
        - Pre-processor
          :ref:`EvaluateExpressionsPreProcessor <components-preprocessors-evaluate-expressions>`
          of the core (contains a migration table)

    *   - ``disable`` rendered as content object (``disable = TEXT``)
        - ``disable.expression``, see :ref:`Components <component-by-expression>`.
          A content object throws an ``InvalidConfigurationException`` (code
          1794781862).

    *   - ``DataSourceDB`` query values rendered as content objects
        - ``{expression: ...}``, see
          :ref:`DataSourceDB <persistence-datasourcedb>`. A content object throws
          an ``InvalidConfigurationException`` (code 1794781881).

    *   - ``ConcatenateFields`` constructor arguments (``ContentObjectRenderer``,
          ``TypoScriptService``)
        - none

    *   - ``RenderContentTrait``; ``AbstractComponent`` and ``DataSourceDB`` do not
          implement ``RenderContentInterface`` any more
        - none

Features of content objects such as ``parseFunc``, ``typolink``, ``crop`` or
data from a frontend page (``TSFE:``, ``page:``) have no replacement. Use your
own pre-processor if you need them.

..  _deprecations-pre-processors-replaced-by-the-core:

Pre-processors replaced by the core
-----------------------------------

The pre-processors ``AddArrays``, ``Clean``, ``ConcatenateFields``,
``ImplodeArray``, ``MapFields``, ``MapFieldValues``, ``RemoveFields``,
``SetFieldValue``, ``StringToTime`` and ``UnsetEmptyFields`` are removed
(`#132 <https://github.com/dwenzel/t3import_export/issues/132>`__). The
replacements, their differences and a migration example are listed in
:ref:`Deprecated in 3.2 <deprecations-deprecated-in-32>`.

The pre-processors of the core support ``disable`` like the components of the
extension (core
`#24 <https://github.com/CPS-IT/import-export-core/issues/24>`__).

..  _deprecations-processor-and-factories-of-the-core:

Processor and factories of the core
-----------------------------------

The processor, the task and set models and the factories moved into
``cpsit/import-export-core`` 0.2
(`#71 <https://github.com/dwenzel/t3import_export/issues/71>`__, core
`UPGRADE.md <https://github.com/CPS-IT/import-export-core/blob/main/UPGRADE.md>`__).

..  list-table::
    :header-rows: 1

    *   - Removed
        - Replacement

    *   - ``Service\DataTransferProcessor``
        - ``Service\TransferService::run($tasks)`` (extension), which uses
          ``DataTransferProcessor`` and ``DemandProcessor`` of the core

    *   - ``Domain\Model\TransferTask``, ``TransferSet``, ``Dto\TaskDemand``,
          ``Dto\DemandInterface``
        - the classes with the same names in
          ``CPSIT\ImportExportCore\Domain\Model\``

    *   - ``Domain\Factory\TransferTaskFactory``
        - ``CPSIT\ImportExportCore\Factory\TransferTaskFactory::create($identifier, $settings)``

    *   - ``Factory\FactoryFactory``, ``ComponentFactoryMap``, ``AbstractFactory``,
          ``FactoryInterface``, ``FactoryMapInterface``, the component factories
          (``PreProcessorFactory`` etc.), ``DataSourceFactory``,
          ``DataTargetFactory``
        - ``CPSIT\ImportExportCore\Factory\ComponentFactory`` with the defaults
          ``DataSourceDB`` (source) and ``DataTargetRepository`` (target)

``Domain\Factory\TransferSetFactory`` stays; ``get($settings, $identifier)``
returns the set of the core.

Changes for configurations and custom components:

- ``isDisabled()`` takes ``?ResultInterface`` instead of ``?TaskResult`` as
  third parameter. ``AbstractComponent`` implements ``DisableableInterface``.
- A component configured without ``config`` receives an empty configuration when
  it is created. Components whose ``isConfigurationValid([])`` is false throw an
  ``InvalidConfigurationException``; add the configuration.
- A set that refers to an undefined task throws an
  ``InvalidConfigurationException``; before, the task was skipped.
- Pre-processors, converters, post-processors, initializers and finishers of the
  extension keep working: the core wraps them in adapters. Initializers and
  finishers receive an empty list of records (none of the extension uses it).
  Changes of post-processors to the source record are discarded.
- Core components such as
  ``CPSIT\ImportExportCore\Processor\ValueRulesPreProcessor`` can be used in
  tasks.
- ``Persistence\CompletableSourceInterface``:
  ``complete(ResultInterface $result)`` (called by the core processor) and
  ``fail()`` without arguments.
- ``DataSourceDynamicRepository`` returns arrays of the properties of the domain
  objects (before, the processor converted them).

..  _deprecations-expressions-and-conditions-of-the-core:

Expressions and conditions of the core
--------------------------------------

Expressions and the option ``disable`` are evaluated by
``cpsit/import-export-core`` (core
`#24 <https://github.com/CPS-IT/import-export-core/issues/24>`__). The
configuration does not change.

..  list-table::
    :header-rows: 1

    *   - Removed
        - Replacement

    *   - Pre-processor ``EvaluateExpressions``
        - ``CPSIT\ImportExportCore\Processor\EvaluateExpressionsPreProcessor``,
          same configuration

    *   - ``Expression\ExpressionEvaluator``,
          ``Expression\ExpressionEvaluatorInterface``
        - the classes with the same names in ``CPSIT\ImportExportCore\Expression\``

``AbstractComponent::isDisabled()`` uses
``CPSIT\ImportExportCore\Condition\ConditionEvaluator``. Message IDs in
``disable.if.result.hasMessage`` may now also be a single integer.

..  _deprecations-queue:

Queue
-----

The queue source and target use the queue of ``cpsit/import-export-core`` and
the table ``tx_t3importexport_queue_item``
(`#132 <https://github.com/dwenzel/t3import_export/issues/132>`__). See
:ref:`Queue <persistence-queue>`.

..  list-table::
    :header-rows: 1

    *   - Removed
        - Replacement

    *   - ``Domain\Model\QueueItem``
        - ``CPSIT\ImportExportCore\Queue\QueueItem``, ``QueueItemStatus``

    *   - ``Domain\Repository\QueueItemRepository``
        - ``CPSIT\ImportExportCore\Queue\QueueRepositoryInterface``
          (``DbalQueueRepository`` on ``tx_t3importexport_queue_item``)

    *   - TCA of ``tx_t3importexport_domain_model_queueitem`` (list of queue items
          in the backend) and its labels in ``locallang_db.xlf``
        - the commands ``t3import-export:queue:status`` and
          ``t3import-export:queue:release``

    *   - Configuration of ``DataSourceQueue`` and ``DataTargetQueue``:
          ``identifier`` must begin with ``import.`` or ``export.``
        - any non-empty ``identifier``

Breaking changes:

- Records read by ``DataSourceQueue`` no longer contain ``uid`` (before:
  ``['uid' => ..., 'data' => ...]``, now ``['data' => ...]``). Remove mappings
  or components that use ``uid`` of the queue item; the queue item cannot be
  changed by its ``uid`` any more.
- ``DataTargetQueue`` enqueues only the field ``data`` of a record, as string
  (``['data' => '<data>']``). Before, all fields of the record were written as
  columns of the queue table, e.g. ``status``, ``checksum`` or ``created_date``;
  they are ignored now. Records without a scalar ``data`` are not written
  (``persist()`` returns false).
- ``allowUpdate`` has a new meaning and accepts booleans only: with
  ``allowUpdate: true``, a record that is already in the queue is set back to
  new, also if it was finished or failed. Before, only strings were valid (e.g.
  ``'1'``), and the columns of the existing item were updated from the record;
  its status was not changed unless the record contained it, so the option had
  practically no effect. Strings and integers are now treated as false
  (deprecated, see
  :ref:`Options of the queue source and target <deprecations-options-of-the-queue-source-and-target>`).
  Set ``allowUpdate: true`` only if items that are in the queue should be
  processed again on every run that writes them.
- A record that is already in the queue and is not updated makes ``persist()``
  return false instead of null.
- ``DataSourceQueue::getRecords()`` returns a ``Generator`` instead of an array.
  The items are claimed when the records are iterated, not when ``getRecords()``
  is called. For tasks nothing changes: ``TransferService`` reads the records of
  all tasks (``buildQueue()``) before it processes them, as before. If the task
  fails, the claimed items are marked as failed (until 4.3; queue sources are
  not read in advance since 4.4, see
  :ref:`Queue sources in TransferService <deprecations-queue-sources-in-the-transferservice>`).
- The constructors of ``DataSourceQueue`` and ``DataTargetQueue`` take
  ``CPSIT\ImportExportCore\Queue\QueueRepositoryInterface`` instead of
  ``QueueItemRepository``. Both extend the classes of the core
  (``CPSIT\ImportExportCore\Persistence\DataSourceQueue``, ``DataTargetQueue``).
  Subclasses must follow the changed signatures:
  ``DataTargetQueue::persist(array|object $object, ?array $configuration = null): bool``,
  ``persistAll(mixed $result = null, ?array $configuration = null): void`` and
  ``DataSourceQueue::fail(?\Throwable $error = null): void``. The properties
  ``$targetClass`` and ``DataSourceQueue::$claimedUids`` and the method
  ``DataSourceQueue::release()`` are removed.
- The checksum is computed by the core from queue and record
  (``QueueItem::checksum()``), not as ``sha1(data . identifier)``.
- The column ``data`` of the table ``tx_t3importexport_queue_item`` holds the
  record as JSON (``{"data":"<data>"}``), not the data itself. Adapt code that
  reads the table directly. The column of the queue is ``queue`` (before:
  ``identifier``), the times are ``created_at`` and ``updated_at`` (DATETIME).
- The table ``tx_t3importexport_domain_model_queueitem`` is no longer used. Its
  items are copied into the new table by the upgrade wizard
  ``t3importExport_queueItemMigration``, see
  :ref:`Migration <deprecations-migration>`. The table stays defined through 4.x
  for the wizard and will be removed in 5.0.

..  _deprecations-changes-of-cpsitimport-export-core-06:

Changes of ``cpsit/import-export-core`` 0.6
-------------------------------------------

Changes of core 0.6
(`UPGRADE.md <https://github.com/CPS-IT/import-export-core/blob/main/UPGRADE.md#060>`__)
that concern tasks of the extension:

- The components of a task (``initializers``, ``preProcessors``, ``converters``,
  ``postProcessors``, ``finishers``, ``filters``) run in the order of their
  integer keys; string keys follow in the order of the configuration
  (`core #81 <https://github.com/CPS-IT/import-export-core/issues/81>`__).
  Before, they ran in the order of the merged configuration, and a component
  added by a later file under a new key ran last. Check lists whose integer keys
  are not in ascending order. Use keys such as ``10``, ``20``, so that later
  files can add components in between.
- If a task fails, the processor calls ``fail()`` on the source and the target
  of the core (``Persistence\FailureAwareInterface``) before it passes the
  exception on: ``DataTargetDBAL`` rolls back the rows of the current batch
  (`core #102 <https://github.com/CPS-IT/import-export-core/issues/102>`__). Of
  the sources and targets of the extension, ``DataSourceQueue`` marks the
  claimed items as failed, as it did before, and ``DataTargetDB`` rolls back the
  rows of the current batch (see
  :ref:`DataTargetDB <deprecations-datatargetdb>`).
- ``Dbal\DataTargetDBAL`` has no methods ``quoteColumns()`` and ``types()`` any
  more (`core #98 <https://github.com/CPS-IT/import-export-core/issues/98>`__);
  subclasses that call or override them must drop or copy them.

..  _deprecations-changes-of-cpsitimport-export-core-07:

Changes of ``cpsit/import-export-core`` 0.7
-------------------------------------------

4.0 requires ``cpsit/import-export-core`` ^0.7 (core
`UPGRADE.md <https://github.com/CPS-IT/import-export-core/blob/main/UPGRADE.md>`__).
Changes that concern tasks of the extension:

- If a task fails, the processor calls ``fail()`` first on the target, then on
  the source
  (`core #109 <https://github.com/CPS-IT/import-export-core/issues/109>`__).
  ``DataTargetDB`` rolls back the rows of the current batch before
  ``DataSourceQueue`` marks the claimed items as failed, so the items stay
  failed when both use the same connection.
- ``DataSourceQueue`` marks items as finished or failed only while they are
  still claimed by the run
  (`core #109 <https://github.com/CPS-IT/import-export-core/issues/109>`__,
  `#115 <https://github.com/CPS-IT/import-export-core/issues/115>`__). Items
  released (``queue:release``) or requeued while a task runs stay new and are
  processed again.

..  _deprecations-datasourcedb:

DataSourceDB
------------

``DataSourceDB`` is an adapter on ``DataSourceDBAL`` of the core
(`#132 <https://github.com/dwenzel/t3import_export/issues/132>`__). It stays the
default source of a task. Configurations of earlier versions return the same
records: options without SQL are read by the core, SQL in the options by a
deprecated fallback (see
:ref:`SQL in the options of DataSourceDB <deprecations-sql-in-the-options-of-datasourcedb>`).
As before, the restrictions of TYPO3 (``deleted``, ``hidden``, start and end
time) are not applied, and the connection of the table mapping is used.

Breaking changes for code that uses the class:

- ``DataSourceDB`` extends ``CPSIT\ImportExportCore\Dbal\DataSourceDBAL``. The
  constructor takes ``Dbal\Typo3ConnectionProvider`` (and an optional clock)
  instead of ``ConnectionPool`` and ``DatabaseConnectionService``. The methods
  ``getDatabase()``, ``getDataBase()`` and ``getDatabaseConnectionService()``
  and the properties ``$database``, ``$connectionPool`` and
  ``$connectionService`` (of ``DatabaseTrait``) are removed. Get the connection
  from ``Typo3ConnectionProvider`` or from the ``ConnectionPool`` of TYPO3.
- ``getRecords()`` is declared with the return type ``iterable``. It returns an
  array as before; with the new option ``cursorField`` it returns a
  ``Generator``.
- ``isConfigurationValid()`` checks the options of the core, e.g. ``filter``,
  ``where`` as map and ``cursorField``. Options of the core cannot be combined
  with SQL in the options. A content object or an expression that cannot be
  evaluated is reported by ``getRecords()``, as before.
- Invalid configurations make ``getRecords()`` throw an
  ``InvalidConfigurationException`` with the code 1796500001: an invalid
  configuration of the core, or SQL in the options combined with ``where`` as
  map, ``filter``, ``cursorField``, ``pageSize`` or ``timezone``. Keys of the
  core that were ignored before 4.0 are checked now; values such as
  ``pageSize: '10'``, ``connection: ''``, an unknown ``timezone``, a ``filter``
  that is not a condition or ``cursorField`` together with ``orderBy`` make the
  configuration invalid. Remove such keys or correct their values.
- An empty ``table`` makes the configuration invalid and ``getRecords()`` throw
  the code 1796500001 (before: 1642072670 from ``getRecords()``).
- If both ``config.connection`` and ``identifier`` are set, ``connection`` is
  used and a message is written to the deprecation log.
- ``config.connection`` selects the connection. It had no effect before, but was
  shown in an example of the documentation; remove it or check that it names the
  connection of the table.

..  _deprecations-datatargetdb:

DataTargetDB
------------

``DataTargetDB`` is an adapter on ``DataTargetDBAL`` of the core
(`#132 <https://github.com/dwenzel/t3import_export/issues/132>`__).
Configurations and records of earlier versions write the same rows: a record
with ``__identity`` updates the row with this ``uid`` (nothing is written if
there is no such row), other records are inserted; ``unsetKeys`` and ``skip``
work as before. As before, the DataHandler is not used (no system fields, no
reference index, no cache clearing), and the connection of the table mapping is
used. A functional test compares the rows with those of the class of earlier
versions.

Changed behaviour:

- The rows of a batch are written in one transaction, which is committed after
  the batch. If a task fails, the rows of the current batch are rolled back;
  rows of earlier batches stay. Before, each row was committed when it was
  written, so the rows written before the error stayed in the table. Code that
  calls ``persist()`` itself must call ``persistAll()`` or ``flushBatch()``
  afterwards, otherwise the rows are not committed.
- Values must be scalar or ``null`` (arrays in JSON columns and ``DateTime``
  objects in date and time columns (as the Doctrine type of the column expects)
  are converted and written as before; other arrays and objects are rejected);
  field names must be plain names (letters, digits, underscore); a record must
  not be empty. Such records throw a ``PersistenceException`` (code 1647701464,
  as other write errors before). Before, an array was written as the string
  ``Array``, a field with another name was written if the column existed, and an
  empty record inserted an empty row on MySQL (an SQL error on other platforms).
  Remove or convert such fields before the target, e.g. with ``unsetKeys`` or a
  pre-processor.
- Values are converted to the types of their columns, as before: e.g. ``''`` and
  ``'2.5'`` become ``0`` and ``2`` in an integer column, ``false`` becomes
  ``''`` and ``true`` ``'1'`` in a string column. A record with only
  ``__identity`` does not change the row (before: an SQL error).
- With an ID map (``idMap`` of the task, core), the processor asks the target
  for the ``uid`` of each record. A record skipped by ``skip`` has none: the
  task fails with a ``LogicException`` (code 1796600002). The processor asks for
  the IDs after ``flushBatch()``, so the batch with the skipped record is
  already committed when the task fails. Use ``disable`` instead of ``skip`` in
  tasks with an ID map. Before 4.0, an ID map could not be used with
  ``DataTargetDB``.
- The configuration is checked like the one of ``DataTargetDBAL``: ``table``
  must be a plain name, ``connection`` must not be empty, ``key`` must be a list
  of field names and ``idField`` a plain name. An invalid configuration makes
  ``isConfigurationValid()`` return false and ``persist()`` throw an
  ``InvalidConfigurationException`` with the code 1796600001.
- ``config.connection`` selects the connection. It had no effect before, but was
  shown in an example of the documentation; remove it or check that it names the
  connection of the table. The options ``pid``, ``mode`` and ``updateField`` of
  that example still have no effect.

Breaking changes for code that uses the class:

- ``DataTargetDB`` extends ``CPSIT\ImportExportCore\Dbal\DataTargetDBAL``
  instead of ``Component\AbstractComponent``; it implements
  ``DisableableInterface`` with ``Component\DisableableTrait``, so ``disable``
  works as before. It is ``BatchAwareInterface``, ``FailureAwareInterface`` and
  ``IdentifyingTargetInterface`` of the core.
- The constructor takes ``Dbal\Typo3ConnectionProvider`` instead of
  ``ConnectionPool`` and ``DatabaseConnectionService``. The methods
  ``getDatabase()``, ``getDataBase()`` and ``getDatabaseConnectionService()``
  and the properties of ``DatabaseTrait`` are removed.
- ``persist()`` is declared as
  ``persist(array|object $object, ?array $configuration = null): bool``. It
  returns ``false`` for a skipped record and ``true`` otherwise, as before (the
  core returns whether a row was inserted). Without configuration, the
  configuration of the component is used. Objects throw an
  ``UnexpectedValueException`` (before: a ``TypeError``).
- ``persistAll()`` and ``flushBatch()`` commit the rows; ``fail()`` rolls them
  back.
- The constants ``MISSING_CONNECTION_MESSAGE`` and ``MISSING_CONNECTION_CODE``
  are not used any more. A connection that is not configured throws a
  ``MissingResourceException`` (code 1795351767).

..  _deprecations-exit-codes-of-t3import-exportimport-task:

Exit codes of ``t3import-export:import-task``
---------------------------------------------

..  list-table::
    :header-rows: 1

    *   - Case
        - 3.x
        - 4.0

    *   - Invalid task configuration (e.g. a missing class)
        - no error shown, "Import task successfully processed", exit code 0
        - error message, exit code 1

    *   - Empty task identifier
        - warning, the command went on and returned 2 for the missing configuration
        - warning, exit code 2 at once

    *   - Task not configured
        - 2
        - 2, unchanged

Scripts and monitoring that call the command should treat every exit code other
than 0 as a failure.

..  _deprecations-lookupdb:

LookUpDB
--------

- Without ``singleRow``, an empty result no longer sets a target field that was
  not in the record to ``[]``; the field stays unset. A target field that was in
  the record is removed, as before
  (`#180 <https://github.com/dwenzel/t3import_export/issues/180>`__). Components
  after ``LookUpDB`` that expect the field must accept a missing field, or set a
  scalar default afterwards with the rule ``default`` of
  ``ValueRulesPreProcessor`` of the core.
- With ``keepOrder`` and ``groupBy``, 3.x created invalid SQL: the
  MySQL-specific ``ORDER BY FIELD()`` was appended to the WHERE clause, followed
  by ``GROUP BY``. 4.0 runs the query without sorting. Set ``orderBy`` if the
  grouped rows need an order.
- ``keepOrder: 0`` now turns the sorting off. 3.x sorted whenever ``keepOrder``
  was set (``isset``), also with ``0``; 4.0 sorts only for a non-empty value.
  Remove ``keepOrder: 0`` or set ``keepOrder: 1`` if the rows were sorted
  before. See :ref:`LookUpDB <components-preprocessors-look-up-db>`.

Deprecated in 4.0
=================

..  _deprecations-files:

Files
-----

The file sources and targets moved into ``cpsit/import-export-core`` 0.3
(`#144 <https://github.com/dwenzel/t3import_export/issues/144>`__, core
`#25 <https://github.com/CPS-IT/import-export-core/issues/25>`__). The classes
of the extension extend them and will be removed in 5.0.

..  list-table::
    :header-rows: 1

    *   - Deprecated
        - Replacement

    *   - ``Persistence\DataSourceCSV``
        - ``CPSIT\ImportExportCore\File\DataSourceCSV``

    *   - ``Persistence\DataSourceXML``
        - ``CPSIT\ImportExportCore\File\DataSourceXML``

    *   - ``Persistence\DataTargetCSV``
        - ``CPSIT\ImportExportCore\File\DataTargetCSV``

    *   - ``Persistence\DataSourceDummy``
        - ``CPSIT\ImportExportCore\Persistence\NullDataSource``

    *   - ``Persistence\DataTargetDummy``
        - ``CPSIT\ImportExportCore\Persistence\NullDataTarget``

Paths are resolved as before (``EXT:``, relative to the public directory,
absolute inside the project), see :ref:`Files <persistence-files>`. Changes that
also apply to the deprecated classes:

- ``DataSourceCSV``: a row with more or fewer values than fields is skipped and
  reported as error 1795200501 (before: PHP error). The constructor takes a
  ``ResourceLoaderInterface`` instead of a ``ConfigurationValidatorInterface``.
  The file is no longer checked when the configuration is validated, but when it
  is read.
- ``DataSourceXML``:

  - an empty element becomes ``''`` instead of ``[]``
  - text next to attributes or child elements is kept in ``@value`` (before:
    lost); a record element with only text becomes ``['@value' => 'text']``
    (before: ``[0 => 'text']``)
  - child elements in other namespaces are included
  - an empty or invalid file throws a ``ParseException`` (before: no records, or
    a PHP exception)
  - ``expression`` or ``element`` is required; ``element`` reads large files
    element by element

- ``DataTargetCSV``: writes each record when it is persisted, instead of all
  records in ``persistAll()``. With ``fields``, a file with only the header row
  is written if there are no records (before: no file).

Rules for files and URLs (see :ref:`Files <persistence-files>`); they apply to
the classes of the core and the deprecated ones:

- Files must be in an allowed directory, by default ``fileadmin/`` and
  ``var/import/`` (before: the whole project). Configure others in
  ``$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileDirectories']``.
- ``EXT:`` paths can only be read.
- TYPO3's ``fileDenyPattern`` and, if enabled, ``enforceAllowedFileExtensions``
  apply.
- The CSV components accept only ``csv``, ``tsv`` and ``txt`` files, the XML
  source only ``xml`` files.
- URLs are loaded only from the hosts in
  ``$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']``;
  by default from none (before: all hosts). An entry ``host`` allows only the
  default port of the scheme, ``host:port`` only that port (see
  :ref:`Files <persistence-files-urls>`).
- The rules also apply to ``ValidateXML`` (pre-processor and finisher),
  ``DataTargetXMLStream`` (``template``), ``GenerateFileResource`` and
  ``GenerateUploadFile`` (source file; the target file only for its name, see
  :ref:`Names of written files <persistence-files-names-of-written-files>`) and
  ``ResourcePathConfigurationValidator``.
- ``GenerateFileResource`` and ``GenerateUploadFile`` read local files only
  below the directory of the configured ``sourcePath`` (the path itself if it
  ends with a slash or is an existing directory, else, for a file name prefix,
  its parent directory). Without ``sourcePath``, the values of a record can only
  be URLs (before: any file). Set ``sourcePath`` to the directory of the files,
  e.g. ``fileadmin/import/images/``, and keep only the file names (or paths
  below it) in the records. Relative source paths of ``GenerateFileResource``
  and ``GenerateUploadFile`` are relative to the public directory. See
  :ref:`Files <persistence-files-other-components>`.
- ``GenerateFileResource`` and ``GenerateUploadFile`` do not write files whose
  name contains one of the file extensions ``html``, ``htm``, ``xhtml``,
  ``xht``, ``shtml``, ``shtm``, ``js`` and ``mjs`` in any position, without case
  (e.g. ``page.html``, ``image.jpg.html``, ``page.html.bak``, also archives such
  as ``report.html.zip``) by default; they throw an ``InvalidArgumentException``
  (code 1795400103). Configurations which copy such files from trusted sources
  need
  ``$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowActiveContentTargets'] = true;``
  in ``config/system/additional.php`` (only the boolean ``true``; other values
  have no effect and the commands show a warning). The content of these files is
  not sanitized. XML files are still written.
- The target names of ``GenerateFileResource`` and ``GenerateUploadFile`` need a
  last file extension of letters and digits; names without extension (e.g.
  ``image``) or with other characters in it (e.g. ``image.jpg;a=b``) are refused
  (code 1795400103). Give the source files a file extension.
- Compressed SVG files (``svgz`` in any position of the name, e.g.
  ``image.svgz.zzz``) are refused (code 1795400103). XML files with XHTML or SVG
  elements or an ``xml-stylesheet`` processing instruction are written with a
  warning (1795300503).
- ``DataTargetFileStream`` and ``DataTargetXMLStream`` write their temporary
  file into ``transient/t3import_export/`` of the var directory (before:
  ``typo3temp/tx_importexport_/`` of the public directory, which the web server
  may deliver). The constant ``DataTargetFileStream::TEMP_DIRECTORY`` is no
  longer used and deprecated; subclasses can override
  ``getTemporaryDirectory()``.

Upgrading from 3.3.1: the options of 3.3.1 for files are replaced by
``fileDirectories``. Version 4.0 does not read the options of 3.3.1; rename them
in ``config/system/additional.php``. While they are set, or while
``allowedHosts`` is a string, the import and export commands show a warning, and
each run logs one (``Configuration\FileOptionsCheck``):

..  list-table::
    :header-rows: 1

    *   - 3.3.1
        - 4.0

    *   - ``fileSourceDirectories`` (default ``fileadmin/``, ``var/import/``)
        - ``fileDirectories`` (default ``fileadmin/``, ``var/import/``); one list
          for reading and writing

    *   - ``fileTargetDirectories`` (default ``fileadmin/``, ``typo3temp/``,
          ``var/``)
        - ``fileDirectories``; ``DataTargetCSV`` writes only into these
          directories, by default not into ``typo3temp/`` or other directories of
          ``var/``

    *   - ``fileTargetExtensions`` (default ``csv``, ``tsv``, ``txt``, ``xml``,
          ``json``, ``yaml``, ``yml``)
        - none; ``DataTargetCSV`` of the core writes only ``csv``, ``tsv`` and
          ``txt`` files

    *   - ``allowedHosts`` as list or comma-separated string
        - ``allowedHosts`` as list only; a string allows no host

The rules for names of written files, the port check of ``allowedHosts``, the
check of ``EXT:`` sources and the SVG sanitizing of ``GenerateFileResource`` and
``GenerateUploadFile`` are the same as in 3.3.1. Different exception codes: a
source file that is not allowed throws codes 1795300101 to 1795300103 (3.3.1:
1795400201 to 1795400204), a URL whose host or port is not allowed 1795200302 or
1795200301 (see :ref:`Files <persistence-files-urls>`).

Changes when replacing the deprecated classes with those of the core:

- ``DataSourceXML`` of the core evaluates a relative ``expression`` relative to
  the document; the deprecated class relative to the root element. Use an
  absolute expression, e.g. ``//item`` or ``/rss/channel/item``.
- ``DataTargetCSV`` of the core writes no byte order mark (``bom: false``) and
  always a header row (``header: true``); the deprecated class writes a byte
  order mark, and the header only with ``fields``. Set ``bom`` and ``header`` to
  keep the file as it is.

Data stream
-----------

``ArrayToXMLStream``, ``DataTargetFileStream`` and ``DataTargetXMLStream`` use
the data stream of ``cpsit/import-export-core``
(`#71 <https://github.com/dwenzel/t3import_export/issues/71>`__). The classes of
the extension extend those of the core and will be removed in 5.0.

..  list-table::
    :header-rows: 1

    *   - Deprecated
        - Replacement

    *   - ``Domain\Model\DataStream``
        - ``CPSIT\ImportExportCore\Domain\Model\DataStream``

    *   - ``Domain\Model\DataStreamInterface``
        - ``CPSIT\ImportExportCore\Domain\Model\DataStreamInterface``

``targetClass: CPSIT\T3importExport\Domain\Model\DataStream`` keeps working and
writes a message to the deprecation log. Changes:

- The content is kept in a PSR-7 stream (``getStream()``, ``setStream()``), in
  memory up to 2 MB and in a temporary file beyond. ``getStreamBuffer()`` and
  ``setStreamBuffer()`` are deprecated in the core and still work.
- ``getStreamBuffer()`` returns ``null`` for an empty stream, also before
  anything was set (before: an ``Error``, because the property was not
  initialised). ``setStreamBuffer('')`` and ``setStreamBuffer(null)`` both set
  an empty stream.
- ``ArrayToXMLStream`` writes into the stream of the target class and rewinds
  it. It checks the interface of the core, which the deprecated interface
  extends.
- ``DataTargetFileStream`` and ``DataTargetXMLStream`` accept every object with
  the interface of the core. They rewind the stream if it is seekable and read
  it in chunks of 8 KB. With ``flush``, the stream is closed and replaced by an
  empty one (before: the buffer was set to ``null``). A stream that is not
  readable throws a ``RuntimeException`` (code 1795500101).
- Classes that extend ``Domain\Model\DataStream``: the property ``$buffer`` is
  gone, overrides of ``setStreamBuffer()`` and ``getStreamBuffer()`` are no
  longer called (the components use ``getStream()``), and constructors must call
  ``parent::__construct()``.
- Custom classes that implement ``Domain\Model\DataStreamInterface`` must
  implement ``getStream()`` and ``setStream()``; extend the ``DataStream`` of
  the core instead.

..  _deprecations-options-of-the-queue-source-and-target:

Options of the queue source and target
--------------------------------------

``DataSourceQueue`` and ``DataTargetQueue`` accept the options of earlier
versions and write a message to the deprecation log
(`#132 <https://github.com/dwenzel/t3import_export/issues/132>`__). They will
not be accepted in 5.0.

..  list-table::
    :header-rows: 1

    *   - Deprecated
        - Replacement

    *   - ``DataSourceQueue``: ``batchSize``
        - ``limit`` (integer); ``batchSize`` is used if ``limit`` is not set

    *   - ``DataSourceQueue::KEY_BATCH_SIZE``, ``DEFAULT_BATCH_SIZE``
        - ``KEY_LIMIT``, ``DEFAULT_LIMIT``

    *   - ``DataTargetQueue``: ``allowUpdate`` as string or integer (e.g. ``'1'``)
        - ``allowUpdate: true`` or ``false``. Strings and integers are treated as
          false: before 4.0 they had practically no effect, while
          ``allowUpdate: true`` now sets items that are in the queue back to new.
          Remove the option to keep the previous behaviour.

    *   - ``DataTargetQueue``: field ``identifier`` in the record, used as queue
        - the option ``identifier`` of the target

..  code-block:: yaml

    # before
    source:
      class: CPSIT\T3importExport\Persistence\DataSourceQueue
      config:
        identifier: import.events
        batchSize: 50
    target:
      class: CPSIT\T3importExport\Persistence\DataTargetQueue
      config:
        identifier: import.events
        allowUpdate: '1'

    # after: allowUpdate removed, as '1' had practically no effect before;
    # set allowUpdate: true only if items in the queue should be set back to new
    source:
      class: CPSIT\T3importExport\Persistence\DataSourceQueue
      config:
        identifier: import.events
        limit: 50
    target:
      class: CPSIT\T3importExport\Persistence\DataTargetQueue
      config:
        identifier: import.events

..  _deprecations-sql-in-the-options-of-datasourcedb:

SQL in the options of DataSourceDB
----------------------------------

SQL in the options of ``DataSourceDB`` is read by a fallback with the query
builder of TYPO3, which builds the same query as before 4.0, and writes a
message to the deprecation log
(`#132 <https://github.com/dwenzel/t3import_export/issues/132>`__). The fallback
will be removed in 5.0. It concerns:

- ``where`` as string
- ``join``, ``alias`` and ``groupBy``
- field names with table or alias (``p.uid``), ``AS`` or functions in ``fields``
  and ``orderBy``
- ``limit`` with offset (``10, 20``) or a value that is not a positive integer
- a ``table`` that is not a plain name

Comma-separated ``fields`` and ``orderBy`` with plain field names and a numeric
``limit`` are not deprecated; they are converted into the options of the core.

Selecting the connection with ``identifier`` of the component is deprecated as
well; use ``config.connection``.

..  list-table::
    :header-rows: 1

    *   - Deprecated
        - Replacement

    *   - ``where: 'pid = 1 AND deleted = 0'``
        - ``where: {pid: 1, deleted: 0}``

    *   - ``where: 'pid IN (1, 2)'``
        - ``where: {pid: [1, 2]}``

    *   - ``where: 'tstamp > 1700000000'``, ``<``, ``<>``, ``IS NULL``
        - ``filter: {field: tstamp, op: '>', value: 1700000000}``; groups with
          ``all``, ``any``, ``not``

    *   - ``where`` with ``strtotime()`` in an expression
        - ``filter`` with a relative date, e.g.
          ``value: {date: '-P1D', from: now}``

    *   - ``join`` to filter by a related table
        - ``filter: {exists: {table: ..., match: {...}}}``

    *   - ``join`` to read fields of a related table
        - a pre-processor: ``LookUpDB`` or ``LookupPreProcessor`` of the core
          (fields of a related record) or ``RelationListPreProcessor`` of the
          core (IDs of an MM relation)

    *   - ``groupBy``, ``alias``, SQL in ``fields`` or ``orderBy``
        - no replacement in the core; a view in the database, or a pre-processor

    *   - ``identifier: Legacy`` next to ``class``
        - ``config.connection: Legacy``

..  code-block:: yaml

    # before
    source:
      class: CPSIT\T3importExport\Persistence\DataSourceDB
      identifier: Legacy
      config:
        table: tx_news_domain_model_news
        fields: 'uid,title'
        where: 'pid IN (42,43) AND hidden = 0 AND deleted = 0'
        orderBy: 'datetime DESC'

    # after
    source:
      class: CPSIT\T3importExport\Persistence\DataSourceDB
      config:
        table: tx_news_domain_model_news
        connection: Legacy
        fields: [uid, title]
        where:
          pid: [42, 43]
          hidden: 0
          deleted: 0
        orderBy:
          datetime: DESC

The values of ``where`` and ``filter`` are passed to the database as parameters.
Keep SQL in configurations of the fallback free of values from records or user
input; the configuration must come from trusted sources, as before.

..  _deprecations-records-of-datatargetdb:

Records of DataTargetDB
-----------------------

A record for ``DataTargetDB`` with ``__identity`` and another ``uid`` changes
the ``uid`` of the row ``__identity``. The core cannot change the field that
identifies a row, so a fallback writes the row with the connection of TYPO3, as
before 4.0, in the transaction of the batch, and writes a message to the
deprecation log
(`#132 <https://github.com/dwenzel/t3import_export/issues/132>`__). The fallback
will be removed in 5.0. Change such ``uid`` values in the database directly, or
remove ``uid`` from the record (e.g. with ``unsetKeys: uid``).

The option ``identifier`` in the configuration of ``DataTargetDB`` never had an
effect. It writes a message to the deprecation log and will not be accepted in
5.0; use ``connection`` to select a connection.

..  list-table::
    :header-rows: 1

    *   - Deprecated
        - Replacement

    *   - ``__identity: 12`` with ``uid: 34`` in a record
        - update ``uid`` in the database directly; remove ``uid`` from the record

    *   - ``config.identifier: Legacy``
        - ``config.connection: Legacy``

..  _deprecations-xml-components:

XML components
--------------

``ValidateXML`` (pre-processor and finisher) and ``XMLMapper`` moved into
``cpsit/import-export-core`` 0.6
(`#154 <https://github.com/dwenzel/t3import_export/issues/154>`__, core
`#25 <https://github.com/CPS-IT/import-export-core/issues/25>`__). The classes
of the extension write a message to the deprecation log, work as before through
4.x and will be removed in 5.0.

..  list-table::
    :header-rows: 1

    *   - Deprecated
        - Replacement

    *   - ``Component\PreProcessor\ValidateXML``
        - ``CPSIT\ImportExportCore\Processor\ValidateXMLPreProcessor``

    *   - ``Component\PreProcessor\XMLMapper``
        - ``CPSIT\ImportExportCore\Processor\XMLMapperPreProcessor``

    *   - ``Component\Finisher\ValidateXML``
        - ``CPSIT\ImportExportCore\File\ValidateXMLFinisher``

The extension registers the classes of the core, so that they read files and
URLs with the rules of the extension (see :ref:`Files <persistence-files>`):
``EXT:`` paths, paths relative to the public directory, the allowed directories
(``fileDirectories``) and the allowed hosts (``allowedHosts``). This also
applies to the schemas named in ``xs:include``, ``xs:import``, ``xs:redefine``
and ``xs:override``.

The options keep their names, so in most tasks only ``class`` changes:

..  list-table::
    :header-rows: 1

    *   - Deprecated class, option
        - Core class, option

    *   - ``ValidateXML`` (pre-processor), ``fields: 'a,b'``
        - ``ValidateXMLPreProcessor``, ``fields: 'a,b'`` or ``fields: [a, b]``

    *   - ``ValidateXML`` (pre-processor), ``identifier`` (default ``uid``)
        - ``ValidateXMLPreProcessor``, ``identifier`` (default ``uid``, must be a
          non-empty string)

    *   - ``ValidateXML`` (pre-processor or finisher), ``schema: {file: ...}``
        - the same; with the finisher also ``schema: {url: ...}`` (the deprecated
          finisher ignores ``schema.url``)

    *   - ``ValidateXML`` (pre-processor), ``schema: {url: ...}``
        - ``ValidateXMLPreProcessor``, ``schema: {url: ...}``; ``schema`` must name
          exactly one of ``file`` and ``url``

    *   - ``ValidateXML`` (finisher), ``file`` or ``url``
        - ``ValidateXMLFinisher``, ``file`` or ``url`` (exactly one of them)

    *   - ``ValidateXML`` (finisher), ``target.schema`` (only checked, not used)
        - none, remove it

    *   - ``XMLMapper``, ``fields``
        - ``XMLMapperPreProcessor``, ``fields`` (not empty)

..  code-block:: yaml

    # before
    preProcessors:
      10:
        class: "CPSIT\\T3importExport\\Component\\PreProcessor\\ValidateXML"
        config:
          fields: "body"
          schema:
            file: "EXT:my_extension/Resources/Private/Schema/body.xsd"
      20:
        class: "CPSIT\\T3importExport\\Component\\PreProcessor\\XMLMapper"
        config:
          fields:
            id: "@attribute"
    finishers:
      10:
        class: "CPSIT\\T3importExport\\Component\\Finisher\\ValidateXML"
        config:
          file: "fileadmin/exports/news.xml"
          schema:
            file: "fileadmin/schemas/news.xsd"

    # after
    preProcessors:
      10:
        class: "CPSIT\\ImportExportCore\\Processor\\ValidateXMLPreProcessor"
        config:
          fields: "body"
          schema:
            file: "EXT:my_extension/Resources/Private/Schema/body.xsd"
      20:
        class: "CPSIT\\ImportExportCore\\Processor\\XMLMapperPreProcessor"
        config:
          fields:
            id: "@attribute"
    finishers:
      10:
        class: "CPSIT\\ImportExportCore\\File\\ValidateXMLFinisher"
        config:
          file: "fileadmin/exports/news.xml"
          schema:
            file: "fileadmin/schemas/news.xsd"

Differences when replacing the deprecated classes with those of the core:

- Schema files:

  - the schema itself must have the file type ``xsd`` (before: only the included
    schemas). If the schema or a schema it includes has another type, an
    ``InvalidConfigurationException`` (1795200801) is thrown (before:
    ``MissingResourceException`` 1795300201 for included schemas)
  - with the TYPO3 feature ``security.system.enforceAllowedFileExtensions``,
    ``xsd`` must be in ``$GLOBALS['TYPO3_CONF_VARS']['SYS']['miscfile_ext']``;
    otherwise the schema is rejected (``MissingResourceException`` 1646301113 of
    the pre-processor, 1795200901 of the finisher). This also applies to the
    deprecated classes
  - a schema is loaded and checked once per task. A schema that is not a valid
    XML schema stops the task with a ``ParseException`` (pre-processor
    1795200903, finisher 1795200904); before, the pre-processor logged an error
    for each record and the finisher reported the file as invalid
  - a schema that is missing, empty or outside of the allowed directories and
    hosts, or that includes such a schema, throws a ``MissingResourceException``
    with the code 1646301113 (pre-processor) or 1795200901 (finisher). Before:
    1646301113 or 1508914547 for the schema itself, 1795300201 for included
    schemas, and the ``InvalidArgumentException`` of the path rules (1795300101
    to 1795300103) for a schema path that is not allowed
  - ``schemaLocation`` in ``xs:include`` and the other elements is resolved
    relative to the naming schema only. Use relative locations in schemas named
    by an ``EXT:`` path or a path relative to the public directory; ``EXT:``
    locations in ``schemaLocation``, and relative locations in schemas named by
    an absolute path, cannot be loaded. An empty ``schemaLocation`` throws a
    ``ParseException``
  - schemas that import a URL, e.g. ``http://www.w3.org/2001/xml.xsd``, need the
    host in ``allowedHosts`` (as before) or a local copy of the imported schema
    next to the schema

- ``ValidateXMLPreProcessor``:

  - ``fields`` may also be a list
  - a missing field or a value that is neither a string nor a ``DOMDocument``
    makes the record invalid without a PHP warning; a missing identifier field
    is reported as empty ID
  - the record is passed on in any case, with ``xmlValidationFailed: true`` if a
    field is invalid; the deprecated class returned ``false`` in addition
  - the message of error 1646304431 has no indentation and the libxml message is
    trimmed; its description is ``XML is invalid`` (before: ``XML ist invalid``)
  - the libxml error handling of PHP is restored after each record

- ``ValidateXMLFinisher``:

  - ``file`` must have the file type ``xml``; exactly one of ``file`` and
    ``url`` is required. Paths and hosts are checked when the task runs (before:
    also when the configuration was validated). A file that is missing or not
    allowed is logged as error 1508914547, like an empty file
  - the file is read element by element instead of being loaded into memory
  - the document is not validated against a DTD it contains. Without a schema, a
    well-formed document is valid (before: a document without ``DOCTYPE`` was
    reported as invalid)
  - the additional information of notice 1508776068 is a list of strings
    (``Line 3, column 5: ...``) instead of ``LibXMLError`` objects; the title of
    notice 1508914030 is ``Validation succeeded``
  - error 1508774170 (``target.schema`` not a string) is not used

- ``XMLMapperPreProcessor``:

  - ``fields`` must not be empty; every rule must be ``@attribute``, ``@value``,
    ``@cdata``, ``@separateRow`` or a combination separated by ``|``; ``mapTo``
    must be a non-empty string and ``'@separateRow'`` as key must have the value
    ``true`` (before: ``'@separateRow': '@separateRow'``)
  - a field that is missing in the record is skipped (before: ``@value`` was set
    to ``null`` with a PHP warning); ``@separateRow`` is only added to arrays

- The classes of the core implement the interfaces of the core
  (``process(array $record): array``, ``finish(TaskContext $context)``) and are
  ``final``. Subclasses of the deprecated classes have to be changed into own
  components or decorators.

Deprecated in 3.1
=================

..  list-table::
    :header-rows: 1

    *   - Deprecated
        - Replacement

    *   - Tasks and sets in TypoScript (``module.tx_t3importexport.settings``)
        - YAML files, see :ref:`YAML configuration <yaml-configuration>`. The
          backend modules list tasks and sets from YAML since 3.1 and show a notice
          for tasks and sets from TypoScript.

    *   - Pre-processor ``RenderContent``
        - Pre-processor
          :ref:`EvaluateExpressions <components-preprocessors-evaluate-expressions>`
          (contains a migration table; in 4.0 ``EvaluateExpressionsPreProcessor``
          of the core)

    *   - ``disable`` rendered as content object (``disable = TEXT``)
        - ``disable.expression``, see :ref:`Components <component-by-expression>`

    *   - ``DataSourceDB`` query values rendered as content objects
        - ``{expression: ...}``, see :ref:`DataSourceDB <persistence-datasourcedb>`

    *   - ``ConcatenateFields`` constructor arguments (``ContentObjectRenderer``,
          ``TypoScriptService``)
        - none, the arguments are ignored

    *   - ``RenderContentTrait::getTypoScriptFrontendController()``,
          ``assertTypoScriptFrontendController()`` (since 3.0.1)
        - none

``disable = 1`` and ``disable.if.result.hasMessage`` are not deprecated.

..  _deprecations-deprecated-in-32:

Deprecated in 3.2
=================

These pre-processors have equivalents in ``cpsit/import-export-core`` 0.2 and
are removed in version 4.0
(`#132 <https://github.com/dwenzel/t3import_export/issues/132>`__). They keep
working in 3.x and do not write to the deprecation log, because 3.x requires
core 0.1, which does not contain the replacements yet. Switch to the core
components when updating to 4.0.

..  list-table::
    :header-rows: 1

    *   - Deprecated
        - Replacement (core 0.2)
        - Differences

    *   - ``AddArrays``
        - ``Processor\AddArraysPreProcessor``
        - same configuration; a target value that is no array becomes the first
          element

    *   - ``Clean``
        - ``Processor\CleanPreProcessor``
        - same configuration; unknown options and incomplete ``str_replace``
          options are rejected, ``false`` disables an option

    *   - ``ImplodeArray``
        - ``Processor\ImplodeArrayPreProcessor``
        - same configuration

    *   - ``StringToTime``
        - ``Processor\StringToTimePreProcessor``
        - same configuration

    *   - ``UnsetEmptyFields``
        - ``Processor\UnsetEmptyFieldsPreProcessor``
        - same configuration

    *   - ``SetFieldValue``
        - ``Processor\SetValuesPreProcessor``
        - ``values: {field: value}``, several fields at once

    *   - ``MapFields``
        - ``Processor\ValueRulesPreProcessor``, rule ``copy``
        - one rule per field

    *   - ``MapFieldValues``
        - ``Processor\ValueRulesPreProcessor``, rules ``copy`` and ``map``
        - see below

    *   - ``RemoveFields``
        - ``Processor\ValueRulesPreProcessor``, rule ``remove``
        - nested fields as paths: ``address.street``, ``children.*.hidden``

    *   - ``ConcatenateFields``
        - ``Processor\ValueRulesPreProcessor``, rules ``wrap`` and ``join``
        - see below

Data sources and targets (``DataSourceDB``, ``DataTargetDB``, queue, dummies)
and ``LookUpDB`` are not deprecated yet; they are decided with the adoption of
core 0.2 (`#71 <https://github.com/dwenzel/t3import_export/issues/71>`__).

..  _deprecations-migrating-to-valuerulespreprocessor:

Migrating to ``ValueRulesPreProcessor``
---------------------------------------

The rules are applied in the given order. A value is empty if the field is
missing, ``null`` or ``''``.

..  code-block:: yaml

    preProcessors:
      # before
      - class: "CPSIT\\T3importExport\\Component\\PreProcessor\\MapFields"
        config:
          fields:
            title: header
      - class: "CPSIT\\T3importExport\\Component\\PreProcessor\\MapFieldValues"
        config:
          fields:
            category:
              targetField: pid
              values: {1: 16, 2: 14}
      - class: "CPSIT\\T3importExport\\Component\\PreProcessor\\ConcatenateFields"
        config:
          targetField: address
          fields:
            street: {wrap: "|<br>"}
            zip: {}
            city: {noTrimWrap: "| ||"}
      - class: "CPSIT\\T3importExport\\Component\\PreProcessor\\RemoveFields"
        config:
          fields:
            category: 1
            children: {children: {hidden: 1}}

      # after (4.0); or class: "CPSIT\\ImportExportCore\\Processor\\ValueRulesPreProcessor"
      - component: processor.value-rules@1
        config:
          rules:
            - {rule: copy, field: header, from: title}
            - {rule: copy, field: pid, from: category, when: {field: category, in: [1, 2]}}
            - {rule: map, field: pid, values: {1: 16, 2: 14}, when: {field: category, in: [1, 2]}}
            - {rule: wrap, field: street, suffix: "<br>"}
            - {rule: wrap, field: city, prefix: " "}
            - {rule: join, field: address, from: [address, street, zip, city], separator: ""}
            - {rule: remove, fields: [category, children.*.hidden]}

- ``MapFieldValues``: copy the field to the target field, then map the target
  field. ``MapFieldValues`` does not touch the target field if no value matches;
  the condition ``in`` with the mapped values does the same. If the target field
  is the source field, the ``copy`` rule and the conditions are not needed:
  unmapped values are kept (or replaced by ``otherwise``). ``map`` compares the
  values as strings (``5`` and ``'5'`` match, ``'1.0'`` and ``'1'`` do not),
  while ``MapFieldValues`` compares with ``==`` and takes the last matching
  value.
- ``ConcatenateFields``: wrap each field, then join the target field and the
  fields with an empty separator, because ``ConcatenateFields`` appends to the
  target field. ``wrap`` replaces the value of the source field, like
  ``ConcatenateFields`` does. ``wrap`` treats ``'0'`` and ``0`` as not empty and
  wraps them; ``ConcatenateFields`` does not.
- ``RemoveFields``: a field inside a nested array is a path with dots, ``*``
  stands for every element of a list (the ``children`` option).

..  _deprecations-migration:

Migration
=========

1. Move the tasks and sets from TypoScript to a YAML file in one of the
   configured directories (``yamlConfigurationDirectories``). The command
   ``t3import-export:convert-typoscript`` converts them, see below. Version 4.0
   ignores tasks and sets in TypoScript.
2. Replace content objects by expressions (``RenderContent`` ->
   ``EvaluateExpressionsPreProcessor`` of the core, ``disable = TEXT`` ->
   ``disable.expression``, ``DataSourceDB`` values -> ``{expression: ...}``).
   Replace the pre-processors removed in 4.0 by those of the core, see
   :ref:`Deprecated in 3.2 <deprecations-deprecated-in-32>`, and the deprecated
   file and XML classes, see :ref:`Files <deprecations-files>` and
   :ref:`XML components <deprecations-xml-components>`. Configure the allowed
   directories and hosts if files outside of ``fileadmin/`` and ``var/import/``
   or URLs are read, see :ref:`Files <persistence-files>`.
3. If the queue was used: update the database schema and, before running any
   task, run the upgrade wizard ``t3importExport_queueItemMigration``
   (``vendor/bin/typo3 upgrade:run t3importExport_queueItemMigration``). It
   copies the queue items into the queue table of the core, see
   :ref:`Persistence <persistence-migrating-the-queue-items-of-earlier-versions>`.
   Check tasks that use ``uid`` of the records of ``DataSourceQueue`` or fields
   other than ``data`` in records for ``DataTargetQueue``, and replace the
   deprecated options, see :ref:`Queue <deprecations-queue>`. Use the commands
   ``t3import-export:queue:status`` and ``t3import-export:queue:release``
   instead of the list of queue items in the backend.
4. Replace SQL in the options of ``DataSourceDB`` and ``identifier`` by the
   options of the core, see
   :ref:`SQL in the options of DataSourceDB <deprecations-sql-in-the-options-of-datasourcedb>`.
   Until 5.0 the configurations of earlier versions work unchanged.
5. Check tasks with ``DataTargetDB`` for records with arrays or field names that
   are not plain names, and for code that calls ``persist()`` without
   ``persistAll()``, see :ref:`DataTargetDB <deprecations-datatargetdb>`.
6. Check the deprecation log after running the tasks.

..  _deprecations-converting-typoscript-settings-to-yaml:

Converting TypoScript settings to YAML
======================================

..  code-block:: bash

    vendor/bin/typo3 t3import-export:convert-typoscript \
        EXT:my_sitepackage/Configuration/TypoScript/setup.typoscript \
        --constants=EXT:my_sitepackage/Configuration/TypoScript/constants.typoscript \
        --constants=config/sites/main/settings.yaml \
        --output=packages/my_sitepackage/Configuration/ImportExport/tasks.yaml

- **files** (arguments): TypoScript files, read in the given order. ``@import``
  with ``EXT:`` paths (also with wildcards) is resolved; relative imports are
  not. Only ``module.tx_t3importexport.settings`` (tasks and sets of ``import``
  and ``export``) is converted; everything else is ignored.
- **--constants** (``-c``, repeatable): files with constants. TypoScript files,
  or YAML files such as site settings (a top-level ``settings`` key is used if
  present). ``{$...}`` in the settings is replaced by these values; TypoScript
  constants take precedence over YAML values.
- **--output** (``-o``): YAML file to write (extension ``.yaml`` or ``.yml``) in
  an existing directory; symbolic links and ``..`` segments are not allowed.
  Without it, the YAML is written to the standard output.

The command is meant for the command line; the scheduler does not offer it.
Files with a stream wrapper (e.g. ``ftp://``) are not read or written.

The command lists content objects (e.g. ``TEXT``) and constants without a value.
Content objects are copied as they are; they work in 3.x only and have to be
replaced by expressions for version 4.0. TypoScript conditions (``[...]``) are
not supported; check settings inside conditions by hand. Check the result before
removing the TypoScript configuration.
