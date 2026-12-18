Configuration
=============

All configuration is done via TypoScript. 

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
module.tx_t3importexport.settings.import.set {
  fullImport {
   label = Full Import
   description = This is a really huge import set.
   tasks = event,internet,allTheRest
}
```

## Protected tables
The database components of the extension refuse protected tables, with the
exceptions named below. By default these are

* `be_users`, `be_groups`, `be_sessions`, `fe_sessions`
* `sys_registry`, `sys_file_storage`, `sys_filemounts`, `sys_messenger_messages`
* `tx_scheduler_task`, `tx_scheduler_task_group`
* the database cache tables `cache_hash`, `cache_pages`, `cache_pagesection`,
  `cache_rootline`, `cache_imagesizes` (each with its `_tags` table) and
  `cache_treelist`

Names are compared case-insensitively; quotes, a database name in front
(`database.table`) and `$` around a name are ignored.

### Check of the task configuration
Before a task is created, its whole configuration (all keys and values) is
checked for names of protected tables. A task whose configuration contains
such a name is not created and not run in the scheduler and on the command
line (exception 1795400802). Only the `label` and `description` of the task
itself are not checked; every other word of the configuration is, also field
names, file paths and node names. Example: a source file
`fileadmin/import/be_users.csv` or an XML node `<be_users>` in the
configuration refuses the task.

The same check refuses a task which contains SQL without `allowRawSql` (see
below, exception 1795400803) or not allowed SQL (exception 1795400805), an
Extbase class which is stored in a protected table or cannot be resolved
(`config.targetClass` of `ArrayToDomainObject`, `object.class` of the target
`DataTargetRepository`, `config.class` of `DataSourceDynamicRepository` and the
model of its repository; exceptions 1795400801 and 1795400806), and TypoScript
which uses the getData function `DB:` or `insertData` (exception 1795400807,
see below).

The backend module does not list a refused task and shows an error message
with the task and the reason instead; this applies also to a set with such a
task.

### Checks when the components run
The components check their tables when they run (exception 1795400801):
`DataSourceDB`, `DataTargetDB`, `LookUpDB`, the initializers
`DeleteFromTable`, `InsertMultiple`, `TruncateTables` and `UpdateTable` and the
post processors `SetL10nParent`, `GenerateFileReference` and `RecreateSlug`.
TypoScript which the extension renders for its configuration is refused
(exception 1795400807) if it contains getData `DB:` (case-insensitive, also
`db :`, e.g. in `data` or `dataWrap`) or a true `insertData` (`{DB:...}` can be
assembled while rendering, e.g. from `value` and `wrap`). This applies to the
TypoScript values of `DataSourceDB`, the `fields` of `RenderContent` and the
`disable` option of all components, and is checked before rendering, both when
the task is created and when the component runs. **Breaking:** configurations
which use `insertData` in these places are refused; use `field`, `data` (other
than `DB:`) or `dataWrap` instead. Properties of `data`, `dataWrap` and
`insertData` (stdWrap of these, e.g. `data.wrap`, which can assemble `DB:`)
are not accepted either. This applies to every key with one of these names
which has sub-keys, also to a field name (e.g. `fields.data = TEXT` with
`fields.data.value = x`) or a YAML mapping key: such a task is refused on
purpose (fail closed); rename the field in the configuration.

`DataSourceDynamicRepository`, `DataTargetRepository` and the converter
`ArrayToDomainObject` refuse a domain model class which Extbase stores in a
protected table, and a class with a relation (also a lazy one, also through
related models) to a protected table. They also refuse objects which contain
a related object of a protected table (properties, object storages and arrays;
related objects which are not loaded yet are covered by the check of the
class). `DataSourceDynamicRepository` refuses entity classes which do not
exist or have no repository (exception 1795400806), checks the model of the
repository which it creates, and refuses property paths in `constraints`
(e.g. `author.usergroup`) which lead to a protected table. The type converter
`PersistentObjectConverter` of the extension checks the target type too, but
Extbase uses its own converter for domain models unless this one is chosen
explicitly; the checks above are the ones which apply.

### Not covered
Apart from the refusal of `DB:` and `insertData` above, TypoScript content
objects and functions which the extension renders (`RenderContent`, `disable`
and the TypoScript values of `DataSourceDB`) behave like the frontend
TypoScript of administrators: `CONTENT` and `RECORDS` with their `select`
options, other getData types (e.g. `global:`) and `stdWrap` (also
concatenation of values) are not checked.

Methods of Extbase or FAL objects in records which are called through
expressions or TypoScript use the core APIs without these checks (e.g. the
storage record of a file reference).

Like frontend TypoScript, the TypoScript of a task can read the system
configuration (e.g. `global:TYPO3_CONF_VARS`, including the database
credentials) and call public PHP methods with `userFunc` or `postUserFunc`.
Only give trusted administrators access to the task configuration.

### More protected tables
More tables can be protected in `config/system/additional.php` (or
`typo3conf/AdditionalConfiguration.php`):

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = [
    'tx_myext_token',
    // all tables starting with tx_myext_secret_
    'tx_myext_secret_*',
];
```

`deniedTables` must be an array; other values are ignored. Entries are added
to the default list; the default tables cannot be removed. An entry ending
with `*` protects all tables starting with the text before it. Entries which
are not strings or are empty (also `*` alone) are ignored. Further cache tables
(e.g. of other cache configurations with the database backend) can be added
here. The list cannot be set in TypoScript.

## SQL in the configuration
The following options are added to database queries as SQL text:

| Component | Options (below `config`) |
|---|---|
| `DataSourceDB` (also the default source) | `where`, `join.condition`, `condition.table` (join condition if `join.condition` is not set) |
| `LookUpDB` | `select.where` (string, or `<operator>.condition` and `IN.field`), `select.join.condition`, `select.condition.table`, `select.leftJoin.condition` (with `select.type = selectJoin`) |
| `DeleteFromTable` | `where` |
| `UpdateTable` | `where` |

Other options (e.g. `fields`, `groupBy`, `orderBy`, table names and the
fields of `setFields`) are quoted as identifiers or passed as parameters.

These options are only used if SQL is allowed:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
```

Only the boolean `true` allows SQL. Without it, a task which sets one of the
options is not created (exception 1795400803), and the components refuse the
option when they run (exception 1795400804). `DeleteFromTable` and
`UpdateTable` require `where`, so they can only be used with SQL allowed.

With `allowRawSql`, everybody who can write task configuration (usually
administrators) can run SQL on the database of the TYPO3 installation. The
SQL is checked (after rendering) and refused (exception 1795400805) if it
contains `;`, `--`, `#`, `/*`, `*/`, a backslash, `$`, `U&` followed by a
quote, if it ends inside a literal or quoted identifier (`'`, `"` or
`` ` ``; a doubled quote inside counts as escaped), one of the words `prepare`,
`execute`, `deallocate`, `handler`, `load_file`, `load_extension`, `outfile`,
`dumpfile`, `infile`, `copy`, `lo_import`, `lo_export`, `pg_read_file`,
`pg_read_binary_file`, `pg_ls_dir`, `pg_ls_waldir`, `pg_ls_logdir`,
`pg_ls_tmpdir`, `pg_stat_file`, `ts_stat`, `ts_rewrite`, `information_schema`,
`performance_schema`, `mysql`, `sys`, `pg_catalog`, a word starting with
`query_to_xml`, `table_to_xml`, `cursor_to_xml`, `database_to_xml`,
`schema_to_xml` or `dblink`, or a protected table (exception 1795400801).
This applies also to literals: e.g. `color = '#fff'` or `title = 'Copy'` are
refused. These checks are a safety net, not a complete protection. Restrict
the grants of the database user of TYPO3 where possible.
