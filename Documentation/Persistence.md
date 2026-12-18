Persistence
===========

Import and export tasks use data sources and targets. 

A set of standard sources and targets is included. You may write your own and include them by configuration in TypoScript. 

There exist interfaces for sources and targets. Your custom class **must** implement one of them.

Please see [Overview](./OVERVIEW.md) for the general application flow and detailed description referenced below (non-linked components are not yet documented)
* Sources
    * [DataSourceCSV](./Persistence/DataSourceCSV.md)
    * [DataSourceXML](./Persistence/DataSourceXML.md)
    * DataSourceDB
    * DataSourceDynamicRepository
* Targets
    * [DataTargetDB](./Persistence/DataTargetDB.md)
    * DataTargetFileStream
    * DataTargetRepository
    * [DataTargetXMLStream](./Persistence/DataTargetXMLStream.md)

Protected tables
----------------

Some tables of TYPO3 contain data which an import or export must not read or
change (users, sessions, storages, the registry, scheduler tasks, caches).
The database components of this extension (see the list below) refuse these
tables:

    be_users, be_groups, be_sessions, fe_sessions, sys_registry,
    sys_file_storage, sys_filemounts, sys_messenger_messages,
    tx_scheduler_task, tx_scheduler_task_group,
    cache_hash, cache_hash_tags, cache_pages, cache_pages_tags,
    cache_pagesection, cache_pagesection_tags, cache_rootline,
    cache_rootline_tags, cache_imagesizes, cache_imagesizes_tags,
    cache_treelist

Other cache tables (of extensions) can be added, see below. Names are compared
case-insensitively, without quotes; for `schema.table` each part is checked.

* A task whose configuration contains the name of a protected table (in any
  key or value, also in SQL fragments such as `where`, `fields` or a join
  condition; not in the `label` and `description` of the task) is not
  created. The commands and the scheduler report an error with the name of
  the table (exception code 1795600402). The list of the backend module
  shows an error message instead of the task (or of a set with this task).
  The scan does not know the meaning of a value: a file path or an XML node
  name such as `import/be_users.xml` or `<be_users>` refuses the task too;
  rename the file or map the node with another name.
* The domain object classes of the configuration (`targetClass` of
  ArrayToDomainObject, `object.class` of the target, `class` of
  DataSourceDynamicRepository and the repository it uses) are checked when
  the task is created as well (exception code 1795600402, or 1795600406 if a
  class cannot be resolved). Note: a task whose target `object.class` does
  not exist is refused with this exception (1795600402 with the previous
  exception 1795600406) instead of the former MissingClassException.
* TypoScript which a component renders (DataSourceDB values, RenderContent,
  `disable`) and the task configuration must not read the database with
  getData `DB:` (in `data`, `dataWrap`, `{...}`) or use `insertData`
  (exception code 1795600407 in the component, 1795600402 for the task).
  stdWrap properties of `data`, `dataWrap` and `insertData` (e.g.
  `data.wrap`, `insertData.wrap`) are refused as well, since they can
  assemble a `DB:` expression or turn `insertData` on. The check does not
  know the meaning of a text: any `DB:` which does not follow a letter,
  digit or underscore is refused, also in plain text such as `Export-DB: x`.
  Likewise a key named `data`, `dataWrap` or `insertData` with sub-keys
  refuses the task, also when it is a field name (e.g. `fields.data = TEXT`
  with `fields.data.value = x` in RenderContent) or a key of a mapping;
  rename the field in the configuration. This fails closed on purpose.
* DataSourceDB, DataTargetDB, LookUpDB, the queries (SelectQuery,
  SelectJoinQuery), the initializers DeleteFromTable, InsertMultiple,
  TruncateTables and UpdateTable, DataSourceDynamicRepository,
  DataTargetRepository and ArrayToDomainObject check the table again before
  it is used (exception code 1795600401). For the repositories and
  ArrayToDomainObject, the table which Extbase maps the domain object class
  to is checked; ArrayToDomainObject (after mapping) and DataTargetRepository
  (before saving) also check the classes of all related domain objects which
  are loaded (plain objects are not walked); DataSourceDynamicRepository
  checks the records it reads in the same way. A domain object class is
  also refused if one of its relations (child table, MM table or the table
  of the related class, also for relations without a child table such as
  type group, and recursively for related classes, loaded or lazy) points
  to a protected table, because lazy relations can be loaded later (e.g. by
  TypoScript). The properties of a plain class (e.g. a `targetClass` which
  is no domain object) are followed by their declared types in the same
  way; a type which cannot be determined is skipped. DataSourceDynamicRepository checks the tables
  on the property paths of its constraints (e.g. `author.group.title`).

Not covered: TypoScript content objects which the extension renders (e.g. in
RenderContent, `disable` or in values of DataSourceDB which are rendered by
TypoScript, such as CONTENT or RECORDS) behave like the frontend TypoScript
of administrators and are not checked at their execution. Only the
configuration of the task is scanned for protected table names and for
getData `DB:`, `insertData` and stdWrap properties of `data`, `dataWrap`
and `insertData`; other getData types (e.g. `global:`) and values assembled
by stdWrap elsewhere (e.g. `wrap`, concatenation of parts) are not checked.
Methods of Extbase or FAL objects in records (e.g. the storage record of a
file reference) which are called through expressions or TypoScript use the
core APIs without these restrictions.

Like frontend TypoScript, the TypoScript of a task can read the system
configuration (e.g. `global:TYPO3_CONF_VARS`, including the database
credentials) and call public PHP methods with `userFunc` or `postUserFunc`.
Only give trusted administrators access to the task configuration.

More tables can be protected in `typo3conf/AdditionalConfiguration.php` (or
in `ext_localconf.php` of an extension). An entry ending with `*` protects
all tables starting with this prefix. The list adds to the tables above; it
cannot remove one.

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = [
    'tx_myext_domain_model_account',
    'tx_myext_secret_*',
];
```

The value must be an array of strings; other values are ignored. The list is
not read from TypoScript.

SQL in the configuration (allowRawSql)
--------------------------------------

Some options are used as SQL text: they are neither bound as parameters nor
quoted as identifiers. These options are only used if raw SQL is allowed:

| component | options |
|-----------|---------|
| DataSourceDB (also the default source) | `where` (also after TypoScript rendering) |
| LookUpDB | `select.where` as string; `select.where.AND` / `select.where.OR`: `condition`, `prefix`; `select.where.IN.field`; `select.leftJoin.condition` |
| SelectQuery, SelectJoinQuery, QueryFacade | `where`, `leftJoin.condition` |
| DeleteFromTable | `where` |

Not SQL text (quoted identifiers or bound values): `fields`, `groupBy`,
`orderBy`, `limit` of the queries, `table`, UpdateTable `where` and
`setFields`, InsertMultiple `fields` and `rows`, DataTargetDB, the constraints
of DataSourceDynamicRepository.

By default raw SQL is not allowed. A task whose configuration sets one of
these options (non-empty) is not created (exception code 1795600405); the
components refuse the options too (exception code 1795600403). To allow raw
SQL, add:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
```

Only the boolean `true` allows it. With this setting, everybody who can write
the configuration of tasks (administrators, TypoScript) can run SQL with the
database user of TYPO3. Each fragment is still refused (exception code
1795600404) if it contains `;`, `--`, `#`, `/*`, `*/`, a backslash, `$`
(PostgreSQL dollar quoting), `U&` followed by a
quote, a protected table, one of the words `prepare`, `execute`,
`deallocate`, `handler`, `load_file`, `outfile`, `dumpfile`, `infile`,
`copy`, `lo_import`, `lo_export`, `pg_read_file`, `pg_read_binary_file`,
`pg_ls_dir`, `pg_stat_file`, `information_schema`, `performance_schema`,
`mysql`, `sys`, `pg_catalog`, `ts_stat`, `ts_rewrite`, `pg_ls_waldir`,
`pg_ls_logdir`, `pg_ls_tmpdir`, `load_extension`, or a word starting with `query_to_xml`,
`table_to_xml`, `cursor_to_xml`, `database_to_xml`, `schema_to_xml` or
`dblink`. These checks are a safety net, not a complete protection: SQL
cannot be filtered completely. The checks do not know SQL literals either:
a value such as `'#fff'` or `'Copy'` is refused too. A fragment which ends
inside a literal or quoted identifier (`'`, `"`, backtick; a doubled quote
inside is an escape) is refused, as are backslashes and `$`, so that the
quoted values of records added to a fragment stay literals. For the `where` of the queries used by
LookUpDB only the parts from the configuration are checked (the values of
the record are quoted). We recommend to restrict the grants of the database
user.
