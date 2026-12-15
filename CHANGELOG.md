# Changelog

All notable changes to this extension are documented in this file. The
project follows [Semantic Versioning](https://semver.org/).

This file covers the branch `support/typo3-v13` (version 3.x, TYPO3 13.4).
Each pull request adds its changes to the section `Unreleased`.

Changes up to version 3.2.0 are listed in [ChangeLog](ChangeLog).

## Unreleased

## 3.3.3 - 2026-12-15

### Fixed

* All components of the extension are public and not shared services, and
  the message container of the core is not shared, so that each component
  has its own messages. The factories create
  components with `makeInstance()`, which created private services without
  their dependencies: `DeleteFromTable`, `InsertMultiple`,
  `DataTargetFileStream` and `DataTargetXMLStream` failed with an
  `ArgumentCountError` when the task was created, `ArrayToXMLStream` in
  `isConfigurationValid()`, and `ClearCache` and `GenerateUploadFile` failed
  when they ran
  ([#254](https://github.com/dwenzel/t3import_export/issues/254))
* The example `csv2ttContent` (YAML and TypoScript) reads its CSV file from
  `fileadmin/import/csv2ttContent.csv`, which is allowed by the default
  `fileSourceDirectories`; copy `Resources/Public/Examples/CSV/csv2ttContent.csv`
  there. The example uses the options `allowedFields` and `ignoreIdentity` of
  `DataTargetDB`

### Security

* URLs in the configuration of `DataSourceCSV` and `DataSourceXML` (`url`),
  of the finisher `ValidateXML` (`url`) and of the PreProcessor `ValidateXML`
  (`schema.url`) are loaded like the URLs of `GenerateFileResource`: only with
  http(s), only from hosts listed in
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']`
  (no host by default), with the HTTP settings of TYPO3 and with a check of
  every redirect. A URL or redirect target which is not allowed stops the
  task (exception code 1795400203 or 1795400204). Configurations which load data or schemas from a URL need the
  host (and a port other than the default) in `allowedHosts`, see
  [URLs](Documentation/Components/PreProcessors/GENERATE_FILE.md#urls). A URL
  which cannot be loaded (HTTP error, more than 5 redirects, redirect from
  https to http) gives no data, as before. A value with a scheme
  (`scheme://...`) in `file` is checked like `url`.
* Files in the configuration of these components (`file`, `schema.file`) are
  read only from the directories in
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']`
  (default: `fileadmin/` of the public directory and `import/` of the `var`
  directory), also for `EXT:` paths; `..` segments and stream wrappers are
  refused and symbolic links are resolved. A file which is not allowed stops
  the task (exception code 1795400201 or 1795400202). Configurations which
  read files from other directories (e.g. from an extension) need these
  directories in `fileSourceDirectories`; the list replaces the default list.
* The template of `DataTargetXMLStream` (`template`) is read only from the
  directories in `fileSourceDirectories` with the same rules (also for `EXT:`
  paths). A template which is not allowed stops the task (exception code
  1795400201 or 1795400202); configurations with a template in another
  directory need this directory in `fileSourceDirectories`, see
  [DataTargetXMLStream](Documentation/Persistence/DataTargetXMLStream.md#template)
* `DataSourceXML` parses its XML without network access and without loading
  external entities or DTDs, independent of the defaults of libxml
* Expressions (`disable.expression`) get a read-only view of the task result
  as `result`: only `result.hasMessageWithId(id)` can be called, other
  methods of the task result are not available
* The finisher `DownloadFileStream` sends only files written by
  `DataTargetFileStream` or `DataTargetXMLStream`: the info of the task result
  must be the file object of the target and the real path of the file must be
  a regular file inside the temporary directory of these targets. Other
  existing files stop the task (exception code 1795400301); without a file,
  the finisher returns `false`. If headers have already been sent, the task
  stops (exception code 1795400302). Buffered output is discarded before the
  download, which has the header `X-Content-Type-Options: nosniff`, see
  [DownloadFileStream](Documentation/Components/Finishers/DownloadFileStream.md)
* The option `--yaml-config` of `t3import-export:import-set` and
  `t3import-export:export-set` is only accepted if the command is run
  directly from the console, not by the scheduler or another command
  (exception code 1795400311). The commands stay schedulable without the
  option. The file must be a local file inside one of the directories in
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories']`
  (default: `EXT:t3import_export/Configuration/ImportExport`), also in a
  subdirectory; symbolic links are resolved. Paths with a scheme or stream
  wrapper, `..` segments or control characters are refused (exception code
  1795400312), files outside of these directories too (exception code
  1795400313). Add the directory of such files to
  `yamlConfigurationDirectories`, see
  [Command Line Usage](Documentation/YAML_CONFIGURATION.md#command-line-usage).
  Every YAML file in these directories is loaded as task configuration:
  they must not be writable by backend users (no `fileadmin/` or other FAL
  storage); use a directory in `config/`, e.g. `config/import-export`
* `ArrayToXMLStream` splits the end marker `]]>` in values written as CDATA
  section (`@cdata`) into two sections (`]]]]><![CDATA[>`), so that a value
  stays inside its CDATA section
* `DataTargetXMLStream` without `output: file` writes the XML outside of the
  command line (e.g. in the backend module Export or in a task started in the
  scheduler module) into its temporary file, as with `output: file`, and sets
  the file as info of the task result. The XML is no longer written into the
  response. Add the finisher `DownloadFileStream` for a download. On the
  command line, the XML is written to the standard output as before, see
  [DataTargetXMLStream](Documentation/Persistence/DataTargetXMLStream.md#output)
* `DataTargetFileStream` and `DataTargetXMLStream` (`output: file`) write
  their temporary files into `transient/t3import_export/` of the `var`
  directory instead of `typo3temp/tx_importexport_/` of the public directory,
  with random names (see `Resource\TemporaryFileDirectory`). In installations
  without Composer, the `var` directory is `typo3temp/var/` of the public
  directory, protected by the default web server rules of TYPO3.
  `DownloadFileStream` deletes the file after sending it, also if the client
  aborts the download. Files of earlier versions in `typo3temp/tx_importexport_/`
  of the public directory are not used anymore and should be deleted. The
  constant `DataTargetFileStream::TEMP_DIRECTORY` is deprecated and not used
  anymore. `DataTargetFileStream` sets the file as info of the task result
  only if the file exists
* New options of `DataTargetDB`: `allowedFields` (comma separated list or
  array of the fields which are written; other fields of a record are not
  written, a notice at the end of the task names them, 1795400331) and
  `ignoreIdentity` (records are always inserted, the key `__identity` is
  ignored; notice 1795400332). Invalid values, also an option without value,
  make the configuration invalid. Both are off by default; they are recommended
  for records from sources which are not under your control, see
  [DataTargetDB](Documentation/Persistence/DataTargetDB.md#recommended-options).
  Messages of the target are added to the task result
* New option `ignoreIdentity` of the converter `ArrayToDomainObject`: the key
  `__identity` of a record is not passed to the property mapper, a new object
  is always created. Off by default; recommended for imports which only
  create objects, see
  [ArrayToDomainObject](Documentation/Components/Converters/ArrayToDomainObject.md#recommended-options)
* New options of the PostProcessor `GenerateFileReference`: `allowedStorages`
  (file references are only created for files in the listed storages; other
  files are skipped with a notice, 1795400341, an existing reference is kept)
  and `ignoreIdentity` (the uid of the record which gets the reference is not
  taken from `identityField` of the record; for arrays, no reference record
  is created then). Invalid values, also an option without value, make the
  configuration invalid (1795400342, 1795400343). The option `ignoreIdentity` of `DataTargetDB` does
  not change this component. For array records without identity, the
  component returns `false` instead of failing with a type error. Off by
  default; recommended
  for records from sources which are not under your control, see
  [GenerateFileReference](Documentation/Components/PostProcessors/GenerateFileReferenc.md#recommended-options)
* The database components refuse protected tables: `be_users`, `be_groups`,
  `be_sessions`, `fe_sessions`, `sys_registry`, `sys_file_storage`,
  `sys_filemounts`, `sys_messenger_messages`, `tx_scheduler_task`,
  `tx_scheduler_task_group` and the database cache tables of the core
  (`cache_hash`, `cache_pages`, `cache_pagesection`, `cache_rootline`,
  `cache_imagesizes`, each with `_tags`, and `cache_treelist`). More tables
  (an array; an entry ending with `*` is a prefix) can be added in
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']`;
  the defaults cannot be removed. A task whose configuration names a
  protected table (also in SQL fragments; except `label` and `description`)
  is refused as a whole before it runs, in the backend module, in the
  scheduler and on the command line (exception code 1795400352); a set with
  such a task is refused too. The backend module does not list these tasks
  and sets and shows a message. The database components, the Extbase
  components (`DataSourceDynamicRepository`, `DataTargetRepository`,
  `ArrayToDomainObject`; with the tables of all relations of the class,
  loaded or not, the model of the repository, the loaded related objects and the property paths of constraints; classes which do not
  exist are refused, 1795400356), `SetL10nParent`,
  `RecreateSlug` and `GenerateFileReference` (`tableName`) also refuse a
  protected table when they run (exception code 1795400351). The Extbase
  classes of a task are also checked before it is created. Content objects
  rendered by the components must not use the getData type `DB:`
  (exception code 1795400357); other TypoScript is not restricted.
  **Breaking:** an enabled `insertData` in a task configuration refuses the
  task (exception code 1795400357), because it can assemble `{DB:...}`
  while rendering; so do stdWrap properties of `data`, `dataWrap` and
  `insertData`, also when such a key is a field name or a YAML mapping key
  (`fields.data.value`): rename the field. `t3import-export:import-task` returns a
  failure exit code if the task configuration is invalid, see
  [Protected tables](Documentation/CONFIGURATION.md#protected-tables)
* **Breaking:** options whose value is SQL text (`where` and the join
  conditions of `DataSourceDB` and `LookUpDB`, `where` of `DeleteFromTable`
  and `UpdateTable`) are only accepted with
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;`
  (add this line to `config/system/additional.php` if your tasks use these
  options). Without it, such tasks are refused (exception codes 1795400353,
  1795400354). With it, values with comments, statement separators,
  backslashes, unbalanced quotes, file or system schema functions or
  protected tables are refused (exception code
  1795400355); these checks are a safety net, not a complete protection.
  Everybody who can write task configuration can then run SQL; restrict the
  grants of the database user where possible, see
  [Raw SQL](Documentation/CONFIGURATION.md#raw-sql-allowrawsql)

## 3.3.2 - 2026-11-30

### Security

* `GenerateFileResource` and `GenerateUploadFile` read local files and `EXT:`
  paths only below the directory of the configured `sourcePath` (the source
  path itself if it ends with `/` or is an existing directory, else its parent
  directory). Without a local `sourcePath`, values of records can only be
  URLs. Configurations with local paths in records need a `sourcePath`, see
  [GenerateFileResource](Documentation/Components/PreProcessors/GENERATE_FILE.md#local-files)
* `GenerateFileResource` checks the source and the target name also if a file
  with the same name exists already
* SVG content is detected by its root element (read with XMLReader), also
  with leading whitespace, comments or another file extension, and files with
  `.svg` in any position of the name are sanitized; `.svgz` is refused in any
  position; a warning is
  logged if the sanitizer empties a file (1795300502)
* `GenerateFileResource` and `GenerateUploadFile` refuse target files of the
  types `html`, `htm`, `xhtml`, `xht`, `shtml`, `shtm`, `js` and `mjs` (in any
  position of the name, without case) unless
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowActiveContentTargets']`
  is `true`, and names whose last extension is empty or not only letters and
  digits (code 1795400103). XML files with XHTML or SVG elements or an
  `xml-stylesheet` instruction, or without a root element in the first
  megabyte, are written with a warning (1795300503)

## 3.3.1 - 2026-11-25

### Security

* The command `t3import-export:convert-typoscript` is not offered by the
  scheduler any more; it writes only files with the extension `.yaml` or
  `.yml` in an existing directory (no symbolic links, no `..` segments, no
  control characters) and does not read or write files with a stream wrapper
* `DataTargetCSV` writes only files with an allowed data file type (default:
  `csv`, `tsv`, `txt`, `xml`, `json`, `yaml`, `yml`) inside an allowed
  directory (default: `fileadmin/` and `typo3temp/` of the public directory and
  the `var` directory). Both lists can be configured. Names matching the
  `fileDenyPattern` of TYPO3, `EXT:` paths, `..` segments and stream wrappers
  are refused; symbolic links are resolved. This changes the behaviour of
  existing configurations which write to other directories or file types, see
  [DataTargetCSV](Documentation/Persistence/DataTargetCSV.md#written-files)
  ([#199](https://github.com/dwenzel/t3import_export/pull/199))
* `GenerateFileResource` and `GenerateUploadFile` copy only files whose names
  do not match the `fileDenyPattern` of TYPO3 or its default pattern; the
  target names of `WriteFile` and `MoveFile` are checked the same way. Server
  configuration files (e.g. `.htaccess`, `.user.ini`), names with a colon and
  names ending in a dot or space are refused
  ([#199](https://github.com/dwenzel/t3import_export/pull/199)). Names
  containing `?` or `#` are refused as well
  ([#202](https://github.com/dwenzel/t3import_export/pull/202)). These rules
  also apply to `file` of `DataTargetCSV` (exception code 1795400103).
* `GenerateFileResource` and `GenerateUploadFile` check the source of the
  files they copy
  ([#202](https://github.com/dwenzel/t3import_export/pull/202)). Existing
  configurations which copy files from other directories or from URLs need
  configuration, see
  [GenerateFileResource](Documentation/Components/PreProcessors/GENERATE_FILE.md#source-files):
  * Local files are read only inside allowed directories (default:
    `fileadmin/` of the public directory and `import/` of the `var`
    directory). A list in
    `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']`
    replaces the default list, it does not extend it. `..` segments, control
    characters and stream wrappers are refused; symbolic links are resolved.
  * `EXT:` paths are allowed only as `sourcePath` of the configuration; the
    file must be below that directory inside the extension. A value of a
    record which is an `EXT:` path is refused.
  * URLs are loaded only with http(s) from hosts listed in
    `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']`
    (default: none, so URLs are refused until hosts are listed). An entry
    `host` allows only the default port of the scheme (80, 443), an entry
    `host:port` only that port; `*.example.org` allows subdomains. `*`
    allows every host and port, including internal addresses. Host names are
    not resolved or checked against IP ranges, so do not list names which
    resolve to internal addresses.
  * Redirects are followed by the extension, at most 5, each checked like the
    URL; no redirect from https to http.
  * If `sourcePath` is a URL, the value of a record cannot change its scheme,
    host or port. The path of a URL `sourcePath` is not a boundary.
  * A source which is not allowed throws an exception (codes 1795400201 to
    1795400204) and stops the task, possibly after earlier records were
    imported.
  * The target name is the last segment of the path (for URLs without query
    and fragment); names with `?` or `#` and `.svgz` files are refused. SVG
    files (by extension or MIME type of the content) are sanitized with the
    SVG sanitizer of TYPO3; the MIME type detection is a best effort. HTML,
    XHTML and XML files are not sanitized.
  * Target file names containing `?` or `#` are now refused (exception code
    1795400103), like names with a colon and names ending in a dot or space.
    This affects `file` of `DataTargetCSV`, `target.name` of `WriteFile` and
    `MoveFile`, and the names of local source files of `GenerateFileResource`
    and `GenerateUploadFile` (e.g. `report#1.csv`, `a?b.csv`). Rename such
    files or targets before upgrading.

## 3.3.0 - 2026-11-22

### Security

* `LookUpDB`: values from records are quoted in the `IN` constraint
  ([#161](https://github.com/dwenzel/t3import_export/pull/161))
* `ValidateXML`: included schemas (`xs:include`, `xs:import`, `xs:redefine`,
  `xs:override`) are loaded only from `xsd` files below the directory of the
  main schema; URLs and other locations are denied. External entities and
  external DTDs are not loaded
  ([#167](https://github.com/dwenzel/t3import_export/pull/167))

### Fixed

* The finisher `ValidateXML` validates the document. Before, it failed before
  validating ("Cannot access parser properties before loading data"). This
  changes the behaviour of existing configurations: without
  `config.schema.file`, the document is validated against its DTD, so a
  document without `DOCTYPE` or with an external DTD is reported as invalid;
  with a schema, the schema validation counts. A missing or empty schema file
  is logged as error 1508914547. See
  [ValidateXML](Documentation/Components/Finishers/ValidateXML.md)
  ([#167](https://github.com/dwenzel/t3import_export/pull/167))
* The conflict modes of the finishers `WriteFile` and `MoveFile` are applied
  as named. Before, TYPO3 did not recognise `changeName`, `renameNewFile` and
  `overrideExistingFile` and fell back to `cancel`. This changes the behaviour
  of existing configurations if a target file exists: `changeName` (default of
  `WriteFile`) and `renameNewFile` (default of `MoveFile`) now rename the new
  file, and `overrideExistingFile` now replaces the existing file, instead of
  cancelling. Set `conflictMode = cancel` to keep the previous behaviour
  ([#124](https://github.com/dwenzel/t3import_export/issues/124))
