Configuration
=============

Configuration can be done via TypoScript or modern YAML format. Both approaches provide the same functionality, with YAML offering better readability and structure for complex configurations.

You may put your configuration into any Template record. Best practice is to place all configuration into a file and include it.

## Tasks
An import task is described at the TypoScript path:

```
module.tx_t3importexport.settings.import.tasks.<task identifier>
```

An export task at:
```
module.tx_t3importexport.settings.export.tasks.<task identifier>
```
Identifiers **must** be unique and **must not** contain white space or dots (.)

Configuration for import task with identifier *event*:

```
module.tx_t3importexport.settings.import.tasks {
  event {
    label = Incremental import of events
    description = Imports recent events from foo.com.
   ...
  }
}
```

Each configuration of a task **must** contain the keys
 * source
 * target

 and **may** contain the keys

 * label
 * description
 * initializers
 * preProcessors
 * converters
 * postProcessors
 * finishers

 If *label* and *description* are set they will appear in the Backend module. Otherwise only the key is shown.

 For *description* HTML markup is allowed.

 The keys *initializers*, *preProcessors*, *postProcessors*, *converters*, *postProcessors*, *finishers* **must** contain at least one
 sub-key. Arbitrary identifiers are allowed numbers recommended.

 ```
 ...
     preProcessors {
       10 {
         ... configuration for first pre processor
       }
       20 {
         ... configuration for second pre processor
       }
     }
  ...
 ```

 ## Sets
 An import set is described at the TypoScript path:

 ```
 module.tx_t3importexport.settings.import.sets.<set identifier>
 ```

 An export task at:
 ```
 module.tx_t3importexport.settings.export.sets.<set identifier>
 ```
Identifiers **must** be unique.

Each configuration of a set **must** contain the key
 * tasks

 and **may** contain the keys

 * label
 * description

 If label and description are set they will appear in the Backend module. Otherwise only the key is shown.

Configuration for import set with identifier *fullImport*:

```
module.tx_t3importexport.settings.import.sets {
  fullImport {
   label = Full Import
   description = This is a really huge import set.
   tasks = event,internet,allTheRest
  }
}
```

## YAML Configuration

The extension supports modern YAML configuration files that can be loaded via command line or programmatically. YAML configuration offers better readability and is easier to manage for complex setups.

### Basic YAML Structure

```yaml
import:
  tasks:
    taskName:
      label: "Task Label"
      description: "Task Description"
      source:
        class: "SourceClass"
        config:
          # source-specific configuration
      target:
        class: "TargetClass"
        config:
          # target-specific configuration
      # Optional component configurations
      initializers:
        - class: "InitializerClass"
          config:
            # initializer configuration
      preProcessors:
        - class: "PreProcessorClass"
          config:
            # preprocessor configuration
      converters:
        - class: "ConverterClass"
          config:
            # converter configuration
      postProcessors:
        - class: "PostProcessorClass"
          config:
            # postprocessor configuration
      finishers:
        - class: "FinisherClass"
          config:
            # finisher configuration
  sets:
    setName:
      label: "Set Label"
      description: "Set Description"
      tasks: "task1,task2,task3"

export:
  tasks:
    # export tasks configuration
  sets:
    # export sets configuration
```

### YAML Task Example

Complete example of a YAML import task:

```yaml
import:
  tasks:
    newsImport:
      label: "News Import from CSV"
      description: "Import news articles from external CSV file with field mapping and validation"

      # Initialize by clearing target table
      initializers:
        - class: "CPSIT\\T3importExport\\Component\\Initializer\\TruncateTables"
          config:
            tables: "tx_news_domain_model_news"

      # Data source configuration
      source:
        class: "CPSIT\\T3importExport\\Persistence\\DataSourceCSV"
        config:
          file: "fileadmin/imports/news.csv"
          delimiter: ";"
          enclosure: "\""
          skipLines: 1

      # Data transformation
      preProcessors:
        - class: "CPSIT\\T3importExport\\Component\\PreProcessor\\MapFields"
          config:
            map:
              headline: "title"
              content: "bodytext"
              author_name: "author"
              publish_date: "datetime"
        - class: "CPSIT\\T3importExport\\Component\\PreProcessor\\StringToTime"
          config:
            fields: "datetime"
            format: "Y-m-d H:i:s"

      # Target configuration
      target:
        class: "CPSIT\\T3importExport\\Persistence\\DataTargetDB"
        config:
          table: "tx_news_domain_model_news"
          pid: 123

      # Post-processing
      postProcessors:
        - class: "CPSIT\\T3importExport\\Component\\PostProcessor\\RecreateSlug"
          config:
            field: "path_segment"

      # Finalize with cache clearing
      finishers:
        - class: "CPSIT\\T3importExport\\Component\\Finisher\\ClearCache"
          config:
            cacheGroups: "pages,news"
```

### YAML Set Example

```yaml
import:
  tasks:
    importCategories:
      label: "Import News Categories"
      source:
        class: "CPSIT\\T3importExport\\Persistence\\DataSourceCSV"
        config:
          file: "fileadmin/imports/categories.csv"
      target:
        class: "CPSIT\\T3importExport\\Persistence\\DataTargetDB"
        config:
          table: "sys_category"

    importNews:
      label: "Import News Articles"
      source:
        class: "CPSIT\\T3importExport\\Persistence\\DataSourceCSV"
        config:
          file: "fileadmin/imports/news.csv"
      target:
        class: "CPSIT\\T3importExport\\Persistence\\DataTargetDB"
        config:
          table: "tx_news_domain_model_news"

  sets:
    fullNewsImport:
      label: "Complete News Import"
      description: "Import categories first, then news articles to ensure proper relationships"
      tasks: "importCategories,importNews"
```

### Loading YAML Configuration

#### Command Line Usage

```bash
# Execute specific set from YAML file
vendor/bin/typo3 t3import-export:import-set fullNewsImport --yaml-config config/import-export/sets/news-import.yaml

# Execute export set from YAML
vendor/bin/typo3 t3import-export:export-set newsExport --yaml-config config/import-export/sets/news-export.yaml
```

The file must be inside one of the directories in
`$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories']`,
and the option is only accepted on the console, not in scheduler tasks, see
[Command Line Usage](YAML_CONFIGURATION.md#command-line-usage).

#### Programmatic Loading

```php
use CPSIT\ImportExportCore\Configuration\YamlConfigurationLoader;
use CPSIT\ImportExportCore\Service\YamlConfigurationParser;

$parser = new YamlConfigurationParser();
$loader = new YamlConfigurationLoader($parser);
$configuration = $loader->load('/path/to/config.yaml');

// Configuration is now in TypoScript-compatible format
// $configuration['module']['tx_t3importexport']['settings']
```

## Configuration Validation

The extension includes comprehensive validation for both TypoScript and YAML configurations:

### Common Validation Rules

1. **Required Fields**: `source` and `target` are mandatory for all tasks
2. **Class Validation**: All component classes must exist and implement proper interfaces
3. **Configuration Structure**: Component configurations must follow expected schema
4. **Identifier Uniqueness**: Task and set identifiers must be unique within their scope

### TypoScript Validation

```typoscript
# Enable configuration validation
module.tx_t3importexport.settings.validation.enabled = 1

# Validation strictness levels
module.tx_t3importexport.settings.validation.level = strict
# Options: strict, loose, disabled
```

### YAML Schema Validation

YAML configurations are automatically validated against internal schemas. Invalid configurations will generate clear error messages indicating the specific validation failures.

## Environment-Specific Configuration

### Development Configuration

```yaml
# development.yaml
import:
  tasks:
    debugTask:
      label: "Debug Import Task"
      source:
        class: "CPSIT\\T3importExport\\Persistence\\DataSourceCSV"
        config:
          file: "fileadmin/dev/test-data.csv"
      target:
        class: "CPSIT\\T3importExport\\Persistence\\DataTargetDummy"
        config:
          debug: true
```

### Production Configuration

```yaml
# production.yaml
import:
  tasks:
    productionImport:
      label: "Production Data Import"
      initializers:
        - class: "CPSIT\\T3importExport\\Component\\Initializer\\TruncateTables"
          config:
            tables: "target_table"
            confirmDeletion: true
      source:
        class: "CPSIT\\T3importExport\\Persistence\\DataSourceCSV"
        config:
          file: "/secure/imports/production-data.csv"
      target:
        class: "CPSIT\\T3importExport\\Persistence\\DataTargetDB"
        config:
          table: "target_table"
      finishers:
        - class: "CPSIT\\T3importExport\\Component\\Finisher\\ClearCache"
          config:
            cacheGroups: "all"
```

## Best Practices

### Configuration Management

1. **Separate Environments**: Use different configuration files for dev/staging/production
2. **Version Control**: Store configuration files in version control
3. **Documentation**: Document complex transformations and business logic
4. **Modular Design**: Break complex imports into smaller, manageable tasks

### Security Considerations

1. **File Paths**: Files written by `DataTargetCSV` must have an allowed data
   file type (default: csv, tsv, txt, xml, json, yaml, yml) and must be inside
   an allowed directory (default: `fileadmin/` and `typo3temp/` of the public
   directory and the `var` directory). `EXT:` paths, `..` segments and stream
   wrappers are refused. See [DataTargetCSV](Persistence/DataTargetCSV.md#written-files).
   The names of files copied by `GenerateFileResource` and `GenerateUploadFile`
   and the target names of `WriteFile` and `MoveFile` must not match the
   `fileDenyPattern` of TYPO3 or its default pattern, must not contain a
   colon, `?` or `#` and must not end in a dot or space (exception code
   1795400103; this also applies to `file` of `DataTargetCSV`).
   `GenerateFileResource` and `GenerateUploadFile` refuse active content
   (`html`, `htm`, `xhtml`, `xht`, `shtml`, `shtm`, `js`, `mjs`) unless
   `allowActiveContentTargets` is `true`. Their local source files must be
   below the directory of the configured `sourcePath` and inside an allowed
   directory (default: `fileadmin/` of the public directory and `import/` of
   the `var` directory), or below an `EXT:` path configured as `sourcePath`;
   without a local `sourcePath` only http(s) URLs of an allowed host and port
   (no host by default) are read.
   See [GenerateFileResource](Components/PreProcessors/GENERATE_FILE.md#source-files).
   URLs in the configuration of `DataSourceCSV`, `DataSourceXML` (`url`) and
   `ValidateXML` (`url` of the finisher, `schema.url` of the PreProcessor) are
   loaded the same way: only http(s) URLs of an allowed host and port. Their
   files (`file`, `schema.file`) and the `template` of `DataTargetXMLStream`
   are read only from the directories in `fileSourceDirectories` (default:
   `fileadmin/` of the public directory and `import/` of the `var`
   directory), also for `EXT:` paths.
2. **Database Access**: Limit database permissions for import/export operations.
   The database components refuse protected tables, see
   [Protected tables](#protected-tables)
3. **Validation**: Always validate external data before processing
4. **Logging**: Enable appropriate logging for audit trails

### Protected tables

The database components of the extension refuse to read or write these
tables:

`be_users`, `be_groups`, `be_sessions`, `fe_sessions`, `sys_registry`,
`sys_file_storage`, `sys_filemounts`, `sys_messenger_messages`,
`tx_scheduler_task`, `tx_scheduler_task_group`, `cache_hash`,
`cache_hash_tags`, `cache_pages`, `cache_pages_tags`, `cache_pagesection`,
`cache_pagesection_tags`, `cache_rootline`, `cache_rootline_tags`,
`cache_imagesizes`, `cache_imagesizes_tags` and `cache_treelist`.

More tables (for example further cache tables) can be added in
`config/system/additional.php` (or `ext_localconf.php` of a site package).
The value must be an array; an entry ending with `*` is a prefix. The list
only adds tables, the tables above stay protected:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = [
    'tx_myext_domain_model_secret',
    'tx_myext_private_*',
];
```

Table names are compared without case, quote characters and schema
(`` `BE_USERS` `` and `db.be_users` are `be_users`). The whole configuration
of a task is searched, so a value which only contains the name of a
protected table also refuses the task, for example a file path
`fileadmin/import/be_users.csv` or an XML node name `be_users`.

- **Task configuration**: before a task is created, all keys and string
  values of its configuration (TypoScript or YAML, also from `--yaml-config`)
  are searched for names of protected tables, also inside SQL fragments such
  as `where`, join conditions and subqueries. `label` and `description` of
  the task are not searched. A task which names a protected table is refused
  as a whole, none of its components runs (exception code 1795400352). This
  applies to the backend modules (such tasks and sets are not listed, a
  message names them; starting such a task or set shows the message), to
  the scheduler and to the commands. A set which contains such a task is
  refused too.
- **Components**: `DataTargetDB`, `DataSourceDB`, `LookUpDB`, the
  initializers `DeleteFromTable`, `InsertMultiple`, `TruncateTables` and
  `UpdateTable`, the queries (`SelectQuery`, `SelectJoinQuery`,
  `QueryFacade`), `SetL10nParent`, `RecreateSlug` and `GenerateFileReference`
  (`tableName`) check their tables again when they run (exception code
  1795400351). `DataSourceDB` also checks its query values after rendering
  expressions.
- **Extbase**: the classes in the options `class` of
  `DataSourceDynamicRepository` (and the model of the repository which is
  derived from it), `targetClass` of `DataTargetRepository` and
  `ArrayToDomainObject` and `object.class` of the target are checked with the
  table they are mapped to before the task is created (exception code
  1795400352); a class which does not exist is refused (exception code
  1795400356). A class is also refused if one of its relations (child table
  or MM table in the Extbase mapping, also of the related classes, loaded or
  not) points to a protected table: a relation which is not loaded yet could
  be loaded later, for example by an expression. When they run,
  `DataSourceDynamicRepository`, `DataTargetRepository` and
  `ArrayToDomainObject` check these classes again; `ArrayToDomainObject`
  also checks the tables on the property paths of the record before mapping.
  `ArrayToDomainObject` (after mapping) and `DataTargetRepository` (before
  saving) also check all related objects which are loaded (properties of
  domain objects, object storages and arrays; other objects such as FAL
  objects are not walked); for a class, the declared types of its
  properties are checked too, also of nested plain classes; `DataSourceDynamicRepository`
  checks the model of the repository it uses, the tables on the property
  paths of its constraints (`author.groups.title`) and the related objects of
  the records it read. The type converter of Extbase (not the
  `PersistentObjectConverter` of the extension, which has a lower priority)
  usually loads related objects during the mapping; they are refused by
  these checks, not by the type converter.
- **TypoScript `DB:` and `insertData`**: content objects rendered by the
  components (values of `DataSourceDB`, `RenderContent`, `disable` in
  TypoScript) must not use the getData type `DB:` (also not in `dataWrap`)
  and must not enable `insertData`: with it, a `{DB:...}` can be put
  together while rendering (`value = {D` and `wrap = |B:...}`). Properties
  (stdWrap) of `data`, `dataWrap` and `insertData` are refused for the same
  reason (`data.wrap = D|...`, `insertData.wrap = 1`). This also applies
  when such a key is the name of a field or a key of a YAML mapping (for
  example `fields.data = TEXT` with `fields.data.value = x`): the task is
  refused on purpose, rename the field in the configuration. The whole
  task configuration is checked before the task is created, and the content
  object again before it is rendered (exception code 1795400357).
- **Not covered**: apart from `DB:` and `insertData`, TypoScript content objects which the
  extension renders (`RenderContent`, values of `DataSourceDB` rendered as
  content objects, `disable` conditions in TypoScript and similar) behave
  like the frontend TypoScript of administrators; they are not restricted by
  this list. This includes other getData types (such as `global:`),
  `dataWrap` and values
  concatenated with stdWrap. Expressions can call the public methods of
  objects in records (Extbase objects read by `DataSourceDynamicRepository`,
  including their file references, and FAL objects of `GenerateFileResource`).
  These methods use APIs of the core which are not restricted either: the
  file API of a file object reaches all file storages, can read, write and
  delete files and can open storages for any path inside the project directory or
  `lockRootPath` (including the system configuration).
  Extensions which are called by a component (for example the repository of
  a domain model) are not restricted either.
  Like frontend TypoScript, the TypoScript of a task can read the system
  configuration (e.g. `global:TYPO3_CONF_VARS`, including the database
  credentials) and call public PHP methods with `userFunc` or `postUserFunc`.
  Only give trusted administrators access to the task configuration and the
  YAML configuration directories.

### Raw SQL (allowRawSql)

These options reach the database as SQL text and are only accepted with
`allowRawSql`:

| Component | Options |
|-----------|---------|
| `DataSourceDB` (and the queries `SelectQuery`, `SelectJoinQuery`) | `where`, `condition`, `join.condition`, `leftJoin.condition` |
| `LookUpDB` | `select.where` (also the `condition` and `field` parts of the array form), `select.condition`, `select.join.condition`, `select.leftJoin.condition` |
| `DeleteFromTable` | `where` |
| `UpdateTable` | `where` |

Other options are passed as quoted identifiers (`table`, `fields`,
`groupBy`, `orderBy`, field names) or as bound parameters (values).

```php
// config/system/additional.php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
```

Only `true` (boolean) enables the options. Without it, a task which sets
one of these options is refused before it runs (exception code 1795400353)
and the components refuse the option when they run (exception code
1795400354).

With `allowRawSql`, everybody who can write task configuration (TypoScript,
YAML files in `yamlConfigurationDirectories`; usually administrators) can
run SQL with the permissions of the database user of TYPO3. The values of
these options (after rendering expressions) are refused (exception code
1795400355) if they contain `;`, `--`, `#`, `/*`, `*/`, `U&` followed by a
quote, one of the words `prepare`, `execute`, `deallocate`, `handler`,
`load_file`, `outfile`, `dumpfile`, `infile`, `copy`, `lo_import`,
`lo_export`, `pg_read_file`, `pg_read_binary_file`, `pg_ls_dir`,
`pg_stat_file`, `information_schema`, `performance_schema`, `mysql`, `sys`,
`pg_catalog`, `pg_ls_waldir`, `pg_ls_logdir`, `pg_ls_tmpdir`,
`load_extension`, a word starting with `query_to_xml`, `table_to_xml`,
`cursor_to_xml`, `database_to_xml`, `schema_to_xml` or `dblink`, the
functions `ts_stat` and `ts_rewrite`, a backslash, a fragment which ends
inside a quoted literal or identifier (`'`, `"`, `` ` ``; a doubled quote
inside is an escape), so that values of records which `LookUpDB` adds to a
condition stay inside their own literal, a `$` (dollar quoting) or a
protected table. Literals are not exempt: with
`allowRawSql`, a condition such as `color = '#fff'` or `title = 'Copy'` is
refused too. These checks are a safety net, not a complete protection:
restrict the grants of the database user where possible.

### Performance Optimization

1. **Memory Management**: Use queue processing for large datasets
2. **Batch Processing**: Configure appropriate batch sizes
3. **Index Usage**: Ensure proper database indexes for lookups
4. **Cache Management**: Clear only necessary caches in finishers
