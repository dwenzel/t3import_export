# Changelog

All notable changes to this extension are documented in this file. The
project follows [Semantic Versioning](https://semver.org/).

Each pull request adds its changes to the section `Unreleased`. Breaking
changes and deprecations are also described, with migration steps, in
[Deprecations](Documentation/DEPRECATIONS.rst). See
[CONTRIBUTING.md](CONTRIBUTING.md#releases) for the release steps.

Changes up to version 3.2.0 are listed in [ChangeLog](ChangeLog).

## Unreleased

## 4.6.1 - 2026-12-15

### Security

* The option `--yaml-config` of the commands `import-set`, `export-set`,
  `export-task` and `config:validate` is only allowed when the command is run
  directly on the command line; a command run by the scheduler or by other
  code fails if the option is set (code 1797200101). The file must be a local
  file inside one of the configured `yamlConfigurationDirectories` or their
  subdirectories (real path, symbolic links resolved); stream wrappers, `EXT:`
  paths, `..` segments and null bytes are refused
  (`Configuration\YamlConfigFileCheck`, codes 1797200102 to 1797200104).
  Breaking for calls with a file outside of these directories: move the file
  into a configured directory, e.g. a subdirectory, which is not loaded while
  the extension boots
* `ArrayToXMLStream` splits the end marker `]]>` in values written as CDATA
  section (`@cdata`), so that a value is always written as text of its
  element
* `DataTargetXMLStream` without `output: file` writes the XML outside of the
  command line, e.g. in the backend modules or in the scheduler module, into a
  temporary file as with `output: file`; the XML is no longer written into the
  response. Add the finisher `DownloadFileStream` for a download. On the
  command line, the XML is written to the standard output as before
* `DownloadFileStream` sends only temporary files of the export
  (`transient/t3import_export/` of the var directory, new class
  `Resource\TemporaryFileDirectory`) and deletes them after sending, also if
  the download is aborted. An existing file in another directory is refused
  (code 1797200301), as is sending after the headers were sent (code
  1797200302). Output buffers are removed before sending, and the response has
  the header `X-Content-Type-Options: nosniff`. Temporary files get random
  names. Old files in `typo3temp/tx_importexport_/` should be deleted
* New options to restrict what the records of a task can write, not set by
  default: `allowedFields` and `ignoreIdentity` of `DataTargetDB` (left out
  fields are reported in one notice per table, 1797200401),
  `ignoreIdentity` of `ArrayToDomainObject` (only the record itself, not
  related objects), and `allowedStorages` (notice 1797200502) and
  `ignoreIdentity` of `GenerateFileReference`. Setting them is recommended for
  records from external data, see
  [DataTargetDB](Documentation/Persistence/DataTargetDB.rst)
* The components of the extension and the database components of the core
  refuse protected tables (for what is not covered, see the documentation):
  `be_users`, `be_groups`,
  `be_sessions`, `fe_sessions`, `sys_registry`, `sys_file_storage`,
  `sys_filemounts`, `sys_messenger_messages`, `tx_scheduler_task`,
  `tx_scheduler_task_group` and the database cache tables of the core
  (`cache_hash`, `cache_pages`, `cache_rootline` and others); further tables
  can be added in
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']`
  (new class `Security\TableAccessCheck`). A task whose configuration refers
  to such a table, also in SQL of options such as `where` (only `label` and
  `description` are not searched), is refused before it runs, by the
  scheduler and on the command line (code 1797200602); the backend modules
  leave it out of their lists with an error message, and `config:validate`
  reports it as an error. The database components of the extension, and
  `DataSourceDynamicRepository`, `DataTargetRepository` and
  `ArrayToDomainObject` for classes that Extbase stores in these tables or
  whose relations reach them, loaded or not (also checked by the task factory
  before the task is created), refuse them as well (code 1797200601); a class
  that does not exist is refused (code 1797200605). The backend modules name
  the task or set and the reason. Breaking for tasks that use one of these
  tables or such a model, see
  [Persistence](Documentation/Persistence.rst#protected-tables)
* SQL in task configuration needs the opt-in
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true`:
  `where` as string and `join.condition` of `DataSourceDB`, the conditions of
  `LookUpDB` (`select.where` and others), `where` of `DeleteFromTable` and
  `UpdateTable`. Without it, a task that sets one of them is refused before it
  runs (code 1797200603), and the component refuses it again. With it, SQL
  with `;`, comments, `$`, an open literal, a backslash, `U&"..."` or certain
  keywords and functions is refused (code 1797200604); this is a safety net,
  not a complete protection: the opt-in lets everybody who can write task
  configuration run SQL. Property paths in `constraints` of
  `DataSourceDynamicRepository` refuse protected tables as well (code
  1797200601). Breaking for tasks with SQL in these
  options: use structured options (`where` as map, `filter`, the lookup of the
  core) or add the line above to `config/system/additional.php`, see
  [Persistence](Documentation/Persistence.rst#sql-in-task-configuration-allowrawsql)

## 4.6.0 - 2026-12-06

### Changed

* Requires `cpsit/import-export-core` ^0.12. Breaking for code that calls or
  overrides `DataTargetDB::getTargetId()`, which takes the position of the
  `persist()` call as second parameter, and for subclasses of `DataTargetDB`
  that use the protected state of the core target (`$written` holds the IDs
  by position, new `$position`). The message of the core exception
  1794700024 changed
  ([#290](https://github.com/dwenzel/t3import_export/issues/290), see
  [Deprecations](Documentation/DEPRECATIONS.rst) and the
  [UPGRADE notes of the core](https://github.com/CPS-IT/import-export-core/blob/0.12.0/UPGRADE.md#0120))

### Fixed

* Equal records of one batch, e.g. two new records without ID, get the IDs of
  their own rows in the ID map; before, all got the ID of the first one
  ([#290](https://github.com/dwenzel/t3import_export/issues/290))

## 4.5.0 - 2026-12-06

### Added

* The options of `processor.lookup@1` added in `cpsit/import-export-core`
  0.11 can be used in tasks: `match` entries with `prefix`, further operators
  (`<>`, `<`, `<=`, `>`, `>=`, `like`, `notLike`, `in`, `notIn`) and
  `keepOrder`, `filter` with `all`/`any`/`not` groups and dates relative to
  the current time, columns written to free fields (`{column, field}`), lists
  of rows (`multiple`) and `onMissing: remove`
  ([#235](https://github.com/dwenzel/t3import_export/issues/235), see
  [LookupPreProcessor](https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/LookupPreProcessor.html))

### Changed

* Requires `cpsit/import-export-core` ^0.11. The release has no breaking
  changes, see the
  [changelog of the core](https://github.com/CPS-IT/import-export-core/blob/main/CHANGELOG.md)

### Deprecated

* `LookUpDB` (`processor.lookup-db@1`) and `SetL10nParent`
  (`post-processor.l10n-parent@1`) are deprecated in favour of the core
  pre-processor `processor.lookup@1` and will be removed in 5.0. They write a
  message to the deprecation log and work as before; their identifiers are
  marked as deprecated, so `t3import-export:components` and
  `t3import-export:config:validate` report them. The documentation of both
  components contains a migration. Configurations with joins, `groupBy`, SQL
  in `fields` and `orderBy`, `childRecords` or `OR` with values of the record
  (`LookUpDB`), or that depend on field names and restrictions from the TCA or
  on the role as post-processor (`SetL10nParent`), have no equivalent in the
  core yet and can keep using the deprecated components until 5.0
  ([#235](https://github.com/dwenzel/t3import_export/issues/235), see
  [Deprecations](Documentation/DEPRECATIONS.rst))

## 4.4.0 - 2026-12-06

### Changed

* Requires `cpsit/import-export-core` ^0.10. With a target that implements
  `ReportsRejectedRecordsInterface` of the core, `DataSourceQueue` marks the
  queue items of rejected records as failed instead of finished; the targets
  of the extension and of the core do not implement it. Lookups of
  `processor.lookup@1` and `processor.relation-list@1` pass condition values
  with the type of their column (see
  [Deprecations](Documentation/DEPRECATIONS.rst) and the
  [UPGRADE.md](https://github.com/CPS-IT/import-export-core/blob/main/UPGRADE.md#0100)
  of the core)

### Fixed

* `TransferService` (commands and backend modules) no longer reads tasks
  whose source implements `BatchCompletableSourceInterface` of the core
  (e.g. `DataSourceQueue`) in advance. The processor of the core marks the
  queue items of each written batch as finished, so they stay finished if a
  later batch fails; before, all items of the failed task were marked as
  failed. A queue source now also reads items that an earlier task of the
  same set wrote, and a dry run claims no queue items. If an earlier task of
  a set fails, or the initializer of the queue task throws, its items are no
  longer claimed and marked as failed but stay new; if reading another source
  fails, queue items no longer stay in processing. Batch-wise finishing only
  matters if the queue `limit` (default 10) is larger than the batch size of
  the processor (default 100)
  ([#274](https://github.com/dwenzel/t3import_export/issues/274), see
  [Deprecations](Documentation/DEPRECATIONS.rst))

## 4.3.0 - 2026-12-06

### Added

* The pre-processor `processor.lookup@1` (`LookupPreProcessor`) and the
  filter `filter.not-empty@1` (`NotEmptyFilter`) of
  `cpsit/import-export-core` 0.9 can be used in tasks; the lookup gets its
  connections from the TYPO3 connection pool like the other DBAL components
  of the core. The documentation of `LookUpDB` describes which of its
  configurations can be written with the core lookup; `LookUpDB` and
  `SetL10nParent` are not deprecated
  ([#235](https://github.com/dwenzel/t3import_export/issues/235), see
  [LookupPreProcessor](https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/LookupPreProcessor.html)
  and [NotEmptyFilter](https://cps-it.github.io/import-export-core/Configuration/Components/Filters/NotEmptyFilter.html))

### Changed

* Requires `cpsit/import-export-core` ^0.9. The release has no breaking
  changes, see the
  [changelog of the core](https://github.com/CPS-IT/import-export-core/blob/0.9.0/CHANGELOG.md#090---2026-12-06)
* `SetL10nParent` (`post-processor.l10n-parent@1`) reads the names of the
  fields it sets from the TCA of `parent.table` (`ctrl.transOrigPointerField`,
  `ctrl.translationSource`) and falls back to `l10n_parent` and
  `l10n_source`. Tables with these names behave as before. For tables whose
  TCA names another field, that field is set instead of `l10n_parent` (or
  `l10n_source`), e.g. `l18n_parent` for `tt_content`. The query restrictions used for the parent lookup (deleted,
  hidden, start and end time) are documented
  ([#242](https://github.com/dwenzel/t3import_export/issues/242))
* The documentation pages of components of `cpsit/import-export-core` link
  to the [configuration reference of the core](https://cps-it.github.io/import-export-core/)
  for their options instead of repeating them; they keep what is specific
  to the extension
  ([#276](https://github.com/dwenzel/t3import_export/issues/276))

### Fixed

* Documentation: the section "Case of source IDs" of the ID map page
  describes the binary collation `utf8mb4_bin` of the ID map table
  ([#276](https://github.com/dwenzel/t3import_export/issues/276))

## 4.2.0 - 2026-12-06

### Changed

* Requires `cpsit/import-export-core` ^0.8.2. With 0.8.2, an include of an
  XML schema with `..` segments below a schema given as `EXT:` path is
  rejected by the path resolver as not allowed (code 1795300101), no longer
  as directory not allowed (1795300102); it was rejected before as well
* The documentation in `Documentation/` is written in reStructuredText for
  the TYPO3 render-guides (docs.typo3.org); a workflow renders it
  ([#143](https://github.com/dwenzel/t3import_export/issues/143))

### Deprecated

* `children.maxItems` of the property mapping configures `maxItems` + 1
  children (indexes 0 to `maxItems`). 4.x keeps this behaviour and
  documents it; `ArrayToDomainObject` writes a deprecation message if a
  record has a child with properties at index `maxItems`. 5.0 will
  configure exactly `maxItems` children; see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-maxitems-of-the-property-mapping)
  ([#228](https://github.com/dwenzel/t3import_export/issues/228))
* `ArrayToXMLStream`: the unused property mapper, mapping configuration
  builder and `getMappingConfiguration()`; removal in 5.0, see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-property-mapping-of-arraytoxmlstream)
  ([#240](https://github.com/dwenzel/t3import_export/issues/240))

### Fixed

* `InsertMultiple` adds an error (ID 1796461767) with the reason to the task
  result if the insert fails, instead of failing silently. The documentation
  describes that values can not contain a comma
  ([#243](https://github.com/dwenzel/t3import_export/issues/243))
* The constraint `in` of `DataSourceDynamicRepository` (also within `not`)
  works instead of failing with a `TypeError`. It accepts a comma-separated
  string, an integer or a list of integers. Integer operands of the other
  comparisons, e.g. `equals: { pid: 5 }`, work as well, and the schema of
  `source.extbase-repository@1` accepts them
  ([#222](https://github.com/dwenzel/t3import_export/issues/222))
* `NotEmptyValidator` returns `false` if the configured path does not
  exist, instead of throwing a `MissingArrayPathException`. This affects
  `SetL10nParentConfigurationValidator` (`parent/identityField`)
  ([#224](https://github.com/dwenzel/t3import_export/issues/224))
* `ArrayToXMLStream` writes integer, float and boolean values (also in
  `@value` and attributes) as strings instead of failing with a
  `TypeError`
  ([#226](https://github.com/dwenzel/t3import_export/issues/226))

## 4.1.0 - 2026-12-05

### Added

* Components can be referenced by identifiers in tasks, e.g.
  `processor.set-values@1`, besides class names. The components of the core
  and of the extension are registered by their identifiers
  (`#[AsComponent]`) when the container is built; see
  [Components](Documentation/COMPONENT.rst#component-identifiers)
  ([#229](https://github.com/dwenzel/t3import_export/issues/229))
* Command `t3import-export:components`: lists the registered component
  identifiers and short names with role, task key and class; marks
  deprecated identifiers and the default source and target. Options
  `--role` and `--format` (`table`, `json`); see
  [Components](Documentation/COMPONENT.rst#component-listing-the-components)
  ([#231](https://github.com/dwenzel/t3import_export/issues/231))
* Other extensions register their components with `#[AsComponent]` or the
  tag `import_export.component` in their own `Services.yaml`, with
  identifiers of the form `<role>.<vendor>.<name>@<major>`; an identifier
  registered by two classes fails when the container is built. See
  [Components of other extensions](Documentation/Developer/Components.rst)
  ([#230](https://github.com/dwenzel/t3import_export/issues/230))
* Extension setting `allowClassNames` (default on). When off, tasks
  reference components only by identifier or registered short name; class
  names fail with code 1794230048
  ([#230](https://github.com/dwenzel/t3import_export/issues/230))
* The adapters `DataSourceDB`, `DataTargetDB`, `DataSourceQueue` and
  `DataTargetQueue` are registered under these short names, e.g.
  `class: DataSourceDB`
  ([#230](https://github.com/dwenzel/t3import_export/issues/230))
* `ComponentRegistry` of the core is a public service, also as
  `ComponentRegistryInterface` and `ComponentIdentifierRegistryInterface`,
  e.g. to list the registered identifiers
* `DataTargetDB` accepts the options `mode` (`upsert`, `update-only`) and
  `targetIdField` of `DataTargetDBAL` of the core
* The queue repository is also registered as
  `ClaimAwareQueueRepositoryInterface` and
  `ClaimReleasingQueueRepositoryInterface`; a failed run of
  `DataSourceQueue` sets items that it claimed but did not read back to new.
  `TransferService` (commands and backend modules) reads all records in
  advance (`buildQueue()`), so there the claimed items of a failed task are
  still marked as failed
* JSON schemas (draft 2020-12) for the options of the 22 components of the
  extension with an identifier, in `Resources/Private/Schema/`, with the
  conventions and `$id`s of the schemas of the core; see
  [Schemas](Documentation/Schemas.rst)
  ([#232](https://github.com/dwenzel/t3import_export/issues/232))
* Command `t3import-export:config:validate`: checks the tasks against the
  schemas of the components of the core and the extension, reports errors
  per task, component and option, components that cannot be checked, and
  the identifiers of components referenced by class name. Requires
  `opis/json-schema` (suggested, not required)
* `ComponentSchemaRegistry` of the core is a public service with the schemas
  of the core and of the extension. Configurations are still not validated
  when tasks are created.

### Changed

* The documentation and the examples in `Resources/Public/Examples/Yaml`
  reference components by identifier (`component: processor.set-values@1`);
  class names are mentioned as the alternative. The adapters `DataSourceDB`,
  `DataTargetDB`, `DataSourceQueue` and `DataTargetQueue` are referenced by
  their short names (#230), deprecated classes by class name
  ([#231](https://github.com/dwenzel/t3import_export/issues/231))
* Requires `cpsit/import-export-core` ^0.8 and `symfony/expression-language`
  ^7.2; see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-changes-of-cpsitimport-export-core-08)
* Records that a target did not write count as skipped and are not collected
  in the result (core 0.8): records of `DataTargetQueue` that are already in
  the queue ([#248](https://github.com/dwenzel/t3import_export/issues/248))
  and records skipped by `skip` of `DataTargetDB`. With an ID map, `skip`
  no longer fails the task.
* The finishers `DownloadFileStream`, `WriteFile`, `MoveFile` and
  `ValidateXML` return `true` where they returned `false`, since core 0.8
  fails a task if a finisher returns `false`
* Values of `mode` of `DataTargetDB` other than `upsert` and `update-only`
  are deprecated; they had no effect
* The services of the core are loaded without `Schema/`
* The components of the core are public and not shared services, defined in
  `Configuration/Services.php`; each task gets its own instance
* The components of the extension are not shared services any more
  (`_instanceof` of `ComponentInterface` in `Services.yaml`): every task gets
  a new instance, since the clone of `Typo3Instantiator` is shallow
  ([#230](https://github.com/dwenzel/t3import_export/issues/230))

### Deprecated

* Options that the components accept without effect are marked as
  deprecated in the schemas: `identifier` of the table initializers,
  `siteId` of `RecreateSlug`, `mapping` of `TranslateObject`, and `fields`
  and the mapping options of `ArrayToXMLStream`; see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-options-without-effect)

### Fixed

* The queue classes of the core (`Persistence\DataSourceQueue`,
  `Persistence\DataTargetQueue`) can be configured by class name. Before,
  their service definitions were private, and creating them failed with an
  `ArgumentCountError`.
* All components of the extension, including the deprecated ones, are
  public services. Private ones were created by `makeInstance()` without
  their dependencies: `DeleteFromTable`, `InsertMultiple`,
  `DataTargetFileStream` and `DataTargetXMLStream` failed with an
  `ArgumentCountError` when the task was created, `ArrayToXMLStream` failed
  in `isConfigurationValid()`, and `ClearCache` and `GenerateUploadFile`
  had no dependencies and failed when they were run (found by the test of
  the example configurations,
  [#231](https://github.com/dwenzel/t3import_export/issues/231))
* Each component has its own message container. Components created by the
  container got the message container service of the core, which was
  shared: messages that a component logged, e.g. in a task that could not be
  created, appeared in the components of the next task in the same process
  (e.g. several tasks of the scheduler) and could trigger
  `disable.if.result.hasMessage`. The message container of the core is not a
  shared service now
* URLs from the allowed hosts (`allowedHosts`) can be loaded by the
  components that read files themselves, e.g. `GenerateFileResource`,
  `GenerateUploadFile` and the deprecated `ValidateXML`. Before, creating the
  HTTP resource loader failed with an `ArgumentCountError`. `ResourceAccess`
  and `ResourceLoaderFactory` are public services now; the components get
  `ResourceAccess` from the container
  ([#255](https://github.com/dwenzel/t3import_export/issues/255))

## 4.0.1 - 2026-12-02

### Added

* `Resource\AllowedHosts::entries()` returns the normalized entries with
  their ports in the format of `HttpResourceLoader` of the core

### Changed

* Requires `cpsit/import-export-core` ^0.7.1. `ResourceLoaderFactory` passes
  the allowed hosts with their ports (`host:port`) to `HttpResourceLoader` of
  the core, which checks the port since 0.7.1. Before, it passed the host
  names without ports.
* With core 0.7.1, a URL or redirect target on a port that is not allowed
  fails with code 1795200302 instead of 1795200301; in `GenerateFileResource`
  and `GenerateUploadFile` a redirect to such a port stops the task instead
  of logging warning 1795300501
  ([Files](Documentation/Persistence/Files.rst#persistence-files-urls))

## 4.0.0 - 2026-11-30

### Added

* Support for TYPO3 14.3
* The file sources and targets of `cpsit/import-export-core` can be used with
  TYPO3 paths (`EXT:`, relative to the public directory)
* Options `fileDirectories` and `allowedHosts` in
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']`
* `Resource\ResourceAccess` applies the rules for files and URLs to
  components that read or write files themselves
* `Service\TransferService::run($tasks)` runs tasks with the processor of
  the core; it replaces `Service\DataTransferProcessor`
* Command `t3import-export:export-task` (alias `export:task`) runs a single
  export task; it accepts the option `--yaml-config`
  ([#63](https://github.com/dwenzel/t3import_export/issues/63))
* `Dbal\Typo3ConnectionProvider` provides the connections of TYPO3 to the
  DBAL components of the core (`DataSourceDBAL`, `DataTargetDBAL`,
  `RelationListPreProcessor`), which can be used in tasks; `default` is the
  TYPO3 connection `Default`
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))
* Table `tx_t3importexport_queue_item` for the queue of the core and
  `Dbal\QueueRepositoryFactory`, which creates the queue repository of the
  core on it; the repository is registered as `QueueRepositoryInterface`
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))
* Upgrade wizard `t3importExport_queueItemMigration`, which copies the items
  of the queue table `tx_t3importexport_domain_model_queueitem` into the
  queue table of the core; items of all statuses are copied, items in
  processing become new, and the wizard can be run again. Run it before
  running tasks with 4.0
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))
* Commands `t3import-export:queue:status` (alias `queue:status`), which shows
  the number of queue items by status and lists items, and
  `t3import-export:queue:release` (alias `queue:release`), which sets items
  in processing back to new; they replace the list of queue items in the
  backend ([#132](https://github.com/dwenzel/t3import_export/issues/132))
* `DataSourceQueue` accepts the option `limit`
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))
* `DataSourceDB` accepts the options of `DataSourceDBAL` of the core
  (`connection`, `fields` as list, `where` as map, `filter`, `orderBy` as
  map, `cursorField`, `pageSize`, `timezone`)
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))
* `DataTargetDB` accepts the options `connection`, `key` and `idField` of
  `DataTargetDBAL` of the core
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))
* Table `tx_t3importexport_id_map` for the ID map of the core and
  `Dbal\IdMapFactory`, which creates the ID map of the core on it; the ID map
  is registered as `IdMapInterface`. Tasks can use the option `idMap` and the
  components `TargetIdPreProcessor`, `ResolveReferencePreProcessor` and
  `UnchangedRecordFilter` of the core, e.g. to update the records of earlier
  runs and skip unchanged records
  ([#132](https://github.com/dwenzel/t3import_export/issues/132)). The
  columns `namespace` and `source_id` use the binary collation `utf8mb4_bin`
  on MySQL and MariaDB
  (core [#116](https://github.com/CPS-IT/import-export-core/issues/116));
  trailing spaces are ignored (PAD SPACE), see
  [Persistence](Documentation/Persistence.rst#persistence-id-map-of-the-core)
* `Component\DisableableTrait` implements `disable` for components that do
  not extend `AbstractComponent`
* The XML components of the core (`ValidateXMLPreProcessor`,
  `XMLMapperPreProcessor`, `ValidateXMLFinisher`) can be used in tasks; they
  load schemas and files with the rules of the extension (`EXT:` paths,
  `fileDirectories`, `allowedHosts`)
  ([#154](https://github.com/dwenzel/t3import_export/issues/154))

### Changed

* `t3import-export:import-task` returns 1 instead of 0 for an invalid task
  configuration and 2 right away for an empty task identifier; see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-exit-codes-of-t3import-exportimport-task)
* Requires TYPO3 14.3 and `cpsit/import-export-core` ^0.7. Components of a
  task run in the order of their integer keys (core
  [#81](https://github.com/CPS-IT/import-export-core/issues/81)); see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-changes-of-cpsitimport-export-core-06)
* If a task fails, the processor of the core tells the target before the
  source, and `DataSourceQueue` marks only items that are still claimed by
  the run as finished or failed (core 0.7); see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-changes-of-cpsitimport-export-core-07)
* Tasks are run by the processor of the core; tasks, sets and components are
  created by the factories of the core
  ([#71](https://github.com/dwenzel/t3import_export/issues/71))
* Conditions (`disable`) and expressions are evaluated by the core
* Files are read and written only in allowed directories (by default
  `fileadmin/` and `var/import/`) and with allowed file types; URLs are
  loaded only from allowed hosts (by default none). This applies to all file
  components, including `ValidateXML`, `DataTargetXMLStream`,
  `GenerateFileResource` and `GenerateUploadFile`. The `url` of the data
  sources and of the XML components (`ValidateXML` and the XML components of
  the core) and the URLs of `GenerateFileResource` and `GenerateUploadFile`
  are loaded by `HttpResourceLoader` of the core with the HTTP client and the
  HTTP settings of TYPO3. The loader follows redirects itself (at most five)
  and checks the scheme and the allowed host and port of each redirect; a
  redirect from `https` to `http` is not followed. URLs that redirect to an allowed host are loaded. The
  redirect settings of TYPO3 do not apply to them
  ([Files](Documentation/Persistence/Files.rst#persistence-files-urls)); see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-files)
* The backend modules use the module access `user`
* The file finishers use the resource API of TYPO3 14
* `DataTargetFileStream` and `DataTargetXMLStream` write their temporary files
  to `var/transient/t3import_export/` instead of `typo3temp/` below the public
  directory
* TCA: `searchFields` is replaced by the field option `searchable`; the
  status of queue items is no longer searched in the backend
* The backend modules redirect to the list with an error message for a task
  or set that is not configured
* The export module lists export sets with label and description, like the
  import module ([#62](https://github.com/dwenzel/t3import_export/issues/62))
* `LookUpDB` without `singleRow` no longer sets a target field that was not
  in the record to `[]` for an empty result; the field stays unset; see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-lookupdb)
  ([#180](https://github.com/dwenzel/t3import_export/issues/180))
* `LookUpDB` with `keepOrder` and `groupBy` runs the query without sorting
  (3.x created invalid SQL); `keepOrder: 0` turns the sorting off; see [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-lookupdb)
  ([#180](https://github.com/dwenzel/t3import_export/issues/180))
* `DataSourceQueue` and `DataTargetQueue` are adapters on the queue
  components of the core and use the table `tx_t3importexport_queue_item`.
  Records read from the queue no longer contain `uid`. The target enqueues
  only the field `data` of a record, as string (`['data' => '<data>']`, the
  record of the migrated items); other fields are ignored. With
  `allowUpdate: true`, records already in the queue are set back to new;
  strings and integers in `allowUpdate`, which had practically no effect
  before, are treated as false. The
  `identifier` of the queue no longer needs the prefix `import.` or
  `export.`. See
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-queue)
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))
* `DataSourceDB` is an adapter on `DataSourceDBAL` of the core and stays the
  default source. Configurations of earlier versions return the same
  records; SQL in the options is read by a deprecated fallback with the
  query builder of TYPO3. Without `connection`, the connection of the table
  mapping is used, and the restrictions of TYPO3 are not applied, as before.
  The class extends `DataSourceDBAL`; its constructor takes
  `Dbal\Typo3ConnectionProvider`, and `getDatabase()` is removed.
  `getRecords()` is declared as `iterable` (an array, a generator with
  `cursorField`), and `isConfigurationValid()` also checks the options of
  the core and rejects an empty `table`; invalid configurations throw the
  code 1796500001. See
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-datasourcedb)
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))
* `DataTargetDB` is an adapter on `DataTargetDBAL` of the core.
  Configurations and records of earlier versions write the same rows; a
  record with `__identity` updates the row with this `uid`. The rows of a
  batch are written in one transaction and rolled back if the task fails;
  before, each row was committed at once. Values are converted to the
  column types, as before. Values must be scalar or `null`; arrays in JSON
  columns and `DateTime` objects in date and time columns are converted by
  the Doctrine type of the column, as before. Field names must be plain
  names, and records must not be empty (`PersistenceException`
  1647701464). The class extends `DataTargetDBAL` instead of
  `AbstractComponent`; its constructor takes `Dbal\Typo3ConnectionProvider`,
  `getDatabase()` is removed, and invalid configurations throw the code
  1796600001. With an ID map, a record skipped by `skip` fails the task
  (1796600002) after its batch was committed; use `disable`. See
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-datatargetdb)
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))

### Deprecated

* `Persistence\DataSourceCSV`, `DataSourceXML`, `DataTargetCSV`,
  `DataSourceDummy` and `DataTargetDummy`; use the classes of the core
* `Domain\Model\DataStream` and `DataStreamInterface`; use the data stream of
  the core
* `DataTargetFileStream::TEMP_DIRECTORY`
* `DataSourceQueue`: option `batchSize` (use `limit`) and the constants
  `KEY_BATCH_SIZE` and `DEFAULT_BATCH_SIZE`
* `DataTargetQueue`: `allowUpdate` as string or integer (treated as false;
  use a boolean) and
  the queue taken from the field `identifier` of the record
* `DataSourceDB`: SQL in the options (`where` as string, `join`, `alias`,
  `groupBy`, SQL in `fields` and `orderBy`) and the connection selected by
  `identifier`; use the options of the core, see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-sql-in-the-options-of-datasourcedb)
* `DataTargetDB`: a record with `__identity` and another `uid` (changes
  the `uid` of the row) and the option `identifier`, which has no effect;
  see [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-records-of-datatargetdb)
* `Component\PreProcessor\ValidateXML`, `Component\Finisher\ValidateXML`
  and `Component\PreProcessor\XMLMapper`; use `ValidateXMLPreProcessor`,
  `ValidateXMLFinisher` and `XMLMapperPreProcessor` of the core, see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-xml-components)
  ([#154](https://github.com/dwenzel/t3import_export/issues/154))

### Removed

* Support for TYPO3 13; it is maintained on the branch `support/typo3-v13`
* Rendering content with TypoScript: pre-processor `RenderContent`, content
  objects in `disable` and in `DataSourceDB` queries; see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-rendering-content-with-typoscript)
  ([#75](https://github.com/dwenzel/t3import_export/issues/75))
* The pre-processors that the core replaces (`AddArrays`, `Clean`,
  `ConcatenateFields`, `ImplodeArray`, `MapFields`, `MapFieldValues`,
  `RemoveFields`, `SetFieldValue`, `StringToTime`, `UnsetEmptyFields`); see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-pre-processors-replaced-by-the-core)
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))
* Pre-processor `EvaluateExpressions`, `Expression\ExpressionEvaluator` and
  `Expression\ExpressionEvaluatorInterface`; use the classes of the core, see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-expressions-and-conditions-of-the-core)
* `Service\DataTransferProcessor`; use `Service\TransferService`
* `Domain\Model\TransferTask`, `TransferSet`, `Dto\TaskDemand` and
  `Dto\DemandInterface`; use the models of the core
* `Domain\Factory\TransferTaskFactory`, `Factory\FactoryFactory`,
  `ComponentFactoryMap`, `AbstractFactory`, `FactoryInterface`,
  `FactoryMapInterface`, the component factories, `DataSourceFactory` and
  `DataTargetFactory`; use the factories of the core, see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-processor-and-factories-of-the-core)
* `ext_tables.php`
* Tasks and sets in TypoScript (`module.tx_t3importexport.settings`),
  `ext_typoscript_setup.typoscript`, the static template and the TypoScript
  examples; use YAML. The command `t3import-export:convert-typoscript`
  converts existing configurations, see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-typoscript-configuration)
  ([#75](https://github.com/dwenzel/t3import_export/issues/75))
* `Domain\Model\QueueItem`, `Domain\Repository\QueueItemRepository` and
  the TCA of the table `tx_t3importexport_domain_model_queueitem` (list of
  queue items in the backend); use the queue of the core and the commands
  `queue:status` and `queue:release`. The table stays defined through 4.x
  for the upgrade wizard and will be removed in 5.0; see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-queue)
  ([#132](https://github.com/dwenzel/t3import_export/issues/132))

### Fixed

* `ClearCache` clears caches only if the task result has items, and the
  option `classes` works with the task result of the core
* `DownloadFileStream` sends the file of the file info that
  `DataTargetFileStream` sets in the task result and sends nothing if there
  is no file, instead of failing with a type error
* `DataSourceDynamicRepository` passes constraints as arguments to
  `logicalAnd()`/`logicalOr()`, so configurations with `constraints` work on
  TYPO3 14
* `LookUpDB` sorts the rows for `keepOrder` in PHP instead of adding the
  MySQL-specific `ORDER BY FIELD()` to the WHERE clause, so it works on all
  databases and together with AND/OR constraints
  ([#180](https://github.com/dwenzel/t3import_export/issues/180))
* `LookUpDB` does not create invalid SQL (`IN ()`) for empty values and
  returns no result for the record; an IN constraint after AND/OR is joined
  with AND ([#180](https://github.com/dwenzel/t3import_export/issues/180))
* `LookUpDB` with `singleRow` does not read from an empty result
  ([#180](https://github.com/dwenzel/t3import_export/issues/180))
* `LookUpDB` failed on TYPO3 14 because `Persistence\Query\QueryFacade`
  called the removed `QueryBuilder::execute()`
  ([#165](https://github.com/dwenzel/t3import_export/issues/165))
* `SetL10nParent` uses `uid` when `parent.identityField` is not set
  ([#133](https://github.com/dwenzel/t3import_export/issues/133))
* `UpdateTable` applies the configured `types` and accepts fields without a
  type ([#133](https://github.com/dwenzel/t3import_export/issues/133))
* `GenerateFileReference` does not create duplicate reference records for
  array records and skips records without identity
  ([#133](https://github.com/dwenzel/t3import_export/issues/133))

### Security

* The command `t3import-export:convert-typoscript` is not offered by the
  scheduler any more; it writes only files with the extension `.yaml` or
  `.yml` in an existing directory (no symbolic links, no `..` segments, no
  control characters) and does not read or write files with a stream wrapper
* `LookUpDB`: values from records are quoted in the `IN` constraint
* Symbolic links are resolved before the allowed directories are checked; a
  link inside an allowed directory that points outside of it is rejected
  (`Resource\Typo3PathResolver`)
* The real path of an `EXT:` path must be inside the directory of the
  extension or of an allowed directory; a symbolic link that points outside
  of them is rejected (`Resource\Typo3PathResolver`)
* The file type rules apply to the name of a symbolic link and of its target
  (`Resource\Typo3PathResolver`); a link whose target has no allowed file
  type (e.g. `data.csv` pointing to `data.csv.1`) is rejected
* ValidateXML: schemas cannot include files or URLs outside the allowed
  locations
* `GenerateFileResource` and `GenerateUploadFile` read local files and
  `EXT:` paths only below the configured `sourcePath`: the file must be below
  the directory of `sourcePath` (the path itself if it ends with a slash or
  is an existing directory, else, for a file name prefix, its parent
  directory; for `EXT:` paths inside the extension). Without
  `sourcePath`, the values of a record can only be URLs. A value of a record
  which names a local file or an `EXT:` path itself is refused (exception
  code 1795300101). Configurations which copy local files without
  `sourcePath` need one, see [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-files)
* `allowedHosts` checks the port: an entry `host` allows only the default
  port of the scheme (80, 443), an entry `host:port` only that port,
  `*.example.org` the subdomains and `*` every host and port. This applies to
  the URL and to the target of every redirect (`Resource\AllowedHosts`,
  `Resource\AllowedHostsClient`). Configurations which load URLs with
  another port need an entry `host:port`, see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-files)
* If `sourcePath` of `GenerateFileResource` or `GenerateUploadFile` is a URL,
  the value of a record cannot change its scheme, host, port or user
  information
* `GenerateFileResource` and `GenerateUploadFile` check the names of the
  files they write: the default `fileDenyPattern` of TYPO3 applies in
  addition to a configured one; server configuration files (e.g.
  `.htaccess`, `.user.ini`, `web.config`), names that are not valid UTF-8,
  names with `?`, `#`, `:` or control characters and names ending in a dot
  or space are refused
  (exception code 1795400103, or 1795300103 for the `fileDenyPattern` and
  file extension rules). For URLs the target name is the last segment
  of the path, without query and fragment
* `GenerateFileResource` and `GenerateUploadFile` copy local files through a
  temporary file in the target directory, like URLs; the target file is
  replaced only when the copy is complete
* `DataTargetCSV` (of the core and the deprecated class of the extension)
  applies the same rules to the name of `file`; e.g. `report#1.csv` or
  `a?b.csv` are refused (`PersistenceException` 1795200702 of the core;
  the previous exception has the code 1795400103, or 1795300103 for
  `fileDenyPattern` and file extensions), see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-files)
* The finishers `WriteFile` and `MoveFile` apply the same rules to
  `target.name`
* The options `fileSourceDirectories`, `fileTargetDirectories` and
  `fileTargetExtensions` of 3.3.1 are not read; use `fileDirectories`, see
  [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-files). If they are set, or if
  `allowedHosts` is a string instead of a list, the import and export
  commands show a warning and `TransferService` logs one for each run
* `GenerateFileResource` and `GenerateUploadFile` sanitize SVG files (by the
  file extension `svg` in any position of the name, e.g. `image.svg.1`, or
  content whose root element is `svg`) with the SVG sanitizer of TYPO3 and
  refuse compressed SVG files (`svgz` in any position, e.g.
  `image.svgz.zzz`; code 1795400103); a warning is
  logged if the sanitizer leaves an empty file. HTML and XML files with
  another root element are not sanitized
* `GenerateFileResource` and `GenerateUploadFile` refuse target names with
  the file extensions `html`, `htm`, `xhtml`, `xht`, `shtml`, `shtm`, `js`
  and `mjs` in any position (e.g. `image.jpg.html`, `page.html.bak`, also
  `report.html.zip`; exception code 1795400103) unless
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowActiveContentTargets']`
  is `true`. Target names need a last file extension of letters and digits
  (code 1795400103). XML files with XHTML or SVG elements or an
  `xml-stylesheet` processing instruction, or whose root start tag is not
  complete within the first megabyte, are written, with a warning
  (1795300503). See [Deprecations](Documentation/DEPRECATIONS.rst#deprecations-files)
