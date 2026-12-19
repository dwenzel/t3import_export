..  _persistence:

===========
Persistence
===========

Import and export tasks use data sources and targets.

A set of standard sources and targets is included. You may write your own and
include them by configuration in YAML.

There exist interfaces for sources and targets. Your custom class **must**
implement one of them.

Please see :ref:`Overview <overview>` for the general application flow and
detailed description referenced below (non-linked components are not yet
documented)

- Sources

  - :ref:`DataSourceCSV <persistence-datasourcecsv>`
  - :ref:`DataSourceXML <persistence-datasourcexml>`
  - :ref:`DataSourceDB <persistence-datasourcedb>`
  - :ref:`DataSourceQueue <persistence-queue-datasourcequeue>`
  - DataSourceDynamicRepository

- Targets

  - :ref:`DataTargetDB <persistence-datatargetdb>`
  - :ref:`DataTargetCSV <persistence-datatargetcsv>`
  - :ref:`DataTargetQueue <persistence-queue-datatargetqueue>`
  - DataTargetFileStream
  - DataTargetRepository
  - DataTargetXMLStream

- :ref:`ID map and state components <persistence-idmap>`

..  _persistence-database-components-of-the-core:

Database components of the core
===============================

The DBAL components of ``cpsit/import-export-core`` can be used in tasks:
``CPSIT\ImportExportCore\Dbal\DataSourceDBAL``, ``DataTargetDBAL``,
``RelationListPreProcessor`` and ``LookupPreProcessor`` (since core 0.9).
Their options are described in the configuration reference of the core:
`DataSourceDBAL <https://cps-it.github.io/import-export-core/Configuration/Components/Sources/DataSourceDBAL.html>`__,
`DataTargetDBAL <https://cps-it.github.io/import-export-core/Configuration/Components/Targets/DataTargetDBAL.html>`__,
`RelationListPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/RelationListPreProcessor.html>`__
and
`LookupPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/LookupPreProcessor.html>`__.
They get their connections from
``CPSIT\T3importExport\Dbal\Typo3ConnectionProvider``, which is registered as
``ConnectionProviderInterface`` of the core:

- ``connection`` names a connection in
  ``$GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']``.
- Without ``connection``, the components use the core name ``default``, which
  stands for the TYPO3 connection ``Default``. ``default`` and ``Default`` are
  the same connection. A TYPO3 connection named ``default`` (lower case) cannot
  be used, since the name always refers to ``Default``.
- The core components do not read the table mapping of TYPO3
  (``$GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']``). For a table mapped to
  another connection, set ``connection`` to the name of that connection.
  ``Typo3ConnectionProvider::getConnectionNameForTable()`` returns the name for
  a table.
- The core components build their queries with the query builder of Doctrine
  DBAL, not with the one of TYPO3, and write without DataHandler. The
  restrictions of TYPO3 (``deleted``, ``hidden``, start and end time,
  workspaces) do not apply, ``tstamp`` and ``crdate`` are not set, and neither
  the reference index nor caches are updated. Filter deleted or hidden records
  in ``where`` or ``filter``, and set system fields in the records yourself.

``DataSourceDB`` and ``DataTargetDB`` are adapters on ``DataSourceDBAL`` and
``DataTargetDBAL``. They accept the options of earlier versions and use the
connection of the table mapping if ``connection`` is not set. The notes above
apply to them as well, as they did before 4.0.

..  code-block:: yaml

    source:
      component: source.database@1
      config:
        table: tx_myext_legacy_record
        connection: Legacy
        where:
          deleted: 0
        cursorField: uid
    target:
      component: target.database@1
      config:
        table: tx_myext_record
        key: [import_id]
        idField: uid

..  _persistence-protected-tables:

Protected tables
================

The components of the extension and the database components of the core
refuse the following tables (exceptions see below):

- ``be_users``, ``be_groups``, ``be_sessions``, ``fe_sessions``
- ``sys_registry``, ``sys_file_storage``, ``sys_filemounts``,
  ``sys_messenger_messages``
- ``tx_scheduler_task``, ``tx_scheduler_task_group``
- the database cache tables of the core: ``cache_hash``, ``cache_hash_tags``,
  ``cache_pages``, ``cache_pages_tags``, ``cache_pagesection``,
  ``cache_pagesection_tags``, ``cache_rootline``, ``cache_rootline_tags``,
  ``cache_imagesizes``, ``cache_imagesizes_tags``, ``cache_treelist``

Other database cache tables, e.g. of extensions, can be added with
``deniedTables`` (``'cache_myext*'``).

Further tables can be protected in ``config/system/additional.php`` (or
``ext_localconf.php`` of a site package). The setting must be an array (a list
of names); any other value is ignored, as are entries that are not non-empty
strings. An entry ending with ``*`` protects all tables whose name starts with
the text before it; a ``*`` alone is ignored. The setting only adds tables; the
tables above stay protected.

..  code-block:: php

    $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = [
        'tx_myext_token',
        'tx_myext_secret_*',
    ];

Names are compared without regard to case, quote characters and a database
name in front (``db.be_users``). Values are split into names byte by byte;
bytes that are not ASCII are part of a name, so that invalid UTF-8 cannot
split or hide a name. A value that cannot be split (an error of the regular
expression) is refused.

- **Configuration of tasks**: before a task is created, its configuration is
  searched for the names of protected tables: the keys and values of all
  options, also SQL in options such as ``where``, ``join`` or ``fields``, and
  the options of the database components of the core (``DataSourceDBAL``,
  ``DataTargetDBAL``, ``LookupPreProcessor``, ``RelationListPreProcessor`` and
  ``filter`` with ``exists``). A task that refers to a protected table is
  refused as a whole in the backend modules, by the scheduler and on the
  command line (``InvalidConfigurationException``, code 1797200602); a set with
  such a task is refused as well. Only ``label`` and ``description`` of the
  task are not searched. Any other value that contains such a name, also as
  plain text, refuses the task. The backend modules leave such tasks and sets
  out of their lists and show an error message. The command
  ``t3import-export:config:validate`` reports such a task as an error.
- **Database components of the extension**: ``DataSourceDB``,
  ``DataTargetDB``, ``LookUpDB`` (and the queries of
  ``Persistence\Query``), ``DeleteFromTable``, ``UpdateTable``,
  ``InsertMultiple``, ``TruncateTables``, ``SetL10nParent`` and
  ``RecreateSlug`` check the table before they access the database (code
  1797200601). ``TruncateTables`` checks all its tables before it truncates
  the first one. ``DataSourceDB`` checks its options again after the values
  ``{expression: ...}`` are evaluated.
- **Domain objects (Extbase)**: ``DataSourceDynamicRepository``,
  ``DataTargetRepository`` and ``ArrayToDomainObject`` refuse a class that
  Extbase stores in a protected table, or whose relations reach one (code
  1797200601): the child and relation tables of all properties and the tables
  of the related classes (also of relations without ``foreign_table``, by the
  type of the property), followed recursively over the declared types of the
  properties, also of plain classes (not of the classes of TYPO3), whether the
  related objects are loaded or not (lazy loading). A model of an extension with a relation to
  ``be_users`` therefore cannot be used in a task. A class that does not exist
  is refused (code 1797200605), and class names are compared as declared.
  ``DataSourceDynamicRepository`` and ``DataTargetRepository`` find the
  repository by the name of the class; they also check the class the
  repository manages. The task factory checks these class options (``class``
  of ``DataSourceDynamicRepository``, ``targetClass`` of ``ArrayToDomainObject``
  and ``DataTargetRepository``) before any component of the task is created;
  ``config:validate`` reports them as error, and a class that does not exist
  as notice (e.g. of an extension that is not installed where it runs).
  ``ArrayToDomainObject`` (after mapping a record), ``DataTargetRepository``
  (before writing) and ``DataSourceDynamicRepository`` (after reading) also
  check the related objects that are loaded: domain objects in properties,
  object storages and arrays (nested at most 64 deep). Other objects, such as
  the resources of FAL, are not walked: they lead to the services of TYPO3;
  their declared types are covered by the check of the class.
  ``DataSourceDynamicRepository`` also checks the
  property paths in ``constraints`` (``author.group.title``). The type
  converter ``Property\TypeConverter\PersistentObjectConverter`` of the
  extension checks the class as well, but only where it is selected: for
  domain objects, the converter of Extbase has a higher priority, so the check
  of the mapped objects is what refuses them.

The tables of the extension itself (queue and ID map) are not affected.

Not covered:

- components of other packages, and PHP code that uses the classes of the
  extension directly, e.g. ``Persistence\Query\QueryFacade``;
- SQL in options with ``allowRawSql`` (see below): the check of SQL is a safety
  net, not a complete protection;
- objects that the type converter of Extbase fetches by ``__identity`` while
  mapping a record: they are read before the check, and checked after mapping,
  before the object is used;
- methods of objects in records (domain objects read by
  ``DataSourceDynamicRepository``, objects of converters, FAL objects of
  ``GenerateFileResource``) that expressions call: they use the APIs of the
  core without these checks. The file API of a file object reaches all file
  storages and their records (``sys_file_storage``), can read, write and
  delete files and can open storages for any path inside the project
  directory (including the system configuration). Only give trusted people
  write access to the YAML configuration directories.

TypoScript content objects (``RenderContent``, ``disable`` with a content
object), ``getData`` (``DB:``, ``global:`` and other types), ``insertData``
and ``stdWrap`` are not supported since 4.0; values are evaluated as
expressions of the core (see above for the methods of objects).

The search for protected tables also refuses a task whose other values contain
such a name, e.g. a file path ``fileadmin/export/be_users.xml`` or an XML node
name ``be_users`` in a mapping: rename the file or node, or leave the name out
of the configuration.

..  _persistence-raw-sql:

SQL in task configuration (``allowRawSql``)
===========================================

Some options of the components of the extension pass their value to the
database as SQL text: not as bound parameter and not as quoted identifier.
They are only accepted if raw SQL is enabled in
``config/system/additional.php``:

..  code-block:: php

    $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

Only ``true`` enables it (not ``1`` or ``'1'``); it is off by default.

..  list-table::
    :header-rows: 1

    *   - Component
        - Options with SQL

    *   - ``DataSourceDB``
        - ``where`` as string (SQL of earlier versions), ``join.condition``

    *   - ``LookUpDB`` (``processor.lookup-db@1``)
        - ``select.where`` as string, ``select.where.AND.condition``,
          ``select.where.OR.condition``, ``select.where.IN.field``,
          ``select.join.condition``, ``select.leftJoin.condition``,
          ``select.condition.table`` (used for the join without
          ``select.join.condition``)

    *   - ``DeleteFromTable``
        - ``where``

    *   - ``UpdateTable``
        - ``where``

An option given as expression (``{expression: ...}``) counts as SQL. Not in the
list, since their values are quoted as identifiers or bound as parameters:
``table``, ``alias``, ``fields``, ``groupBy``, ``orderBy`` and ``limit`` of
``DataSourceDB`` and ``LookUpDB``, ``where`` as map and ``filter`` of
``DataSourceDB``, ``setFields`` of ``UpdateTable``, and the values of the record
in ``LookUpDB`` together with ``prefix`` (quoted as string literal). The database components of the core (``DataSourceDBAL``,
``DataTargetDBAL``, ``LookupPreProcessor``, ``RelationListPreProcessor`` and
``filter``) take structured options only: values are bound as parameters,
names are checked and quoted. They do not need ``allowRawSql``.

Without ``allowRawSql``, a task that sets one of these options (not empty) is
refused before it runs (``InvalidConfigurationException``, code 1797200603):
in the backend modules (the task is left out of the list with an error
message), by the scheduler and on the command line; ``config:validate``
reports it as an error. The component refuses the option again before it
accesses the database.

With ``allowRawSql``, every SQL option is checked (also strings in an option
given as map), after expressions are evaluated. It is refused (code 1797200604)
if it contains

- ``;``, ``--``, ``#``, ``/*``, ``*/`` or ``$`` (also within a string
  literal),
- a backslash, or an end within a string literal or quoted identifier (``'``,
  ``"`` or backtick; a doubled quote is an escaped quote): ``LookUpDB`` adds
  the quoted value of the record after the condition, which must not change
  its structure,
- ``U&`` followed by a quote (case-insensitive),
- one of the words ``prepare``, ``execute``, ``deallocate``, ``handler``,
  ``load_file``, ``outfile``, ``dumpfile``, ``infile``, ``copy``,
  ``lo_import``, ``lo_export``, ``pg_read_file``, ``pg_read_binary_file``,
  ``pg_ls_dir``, ``pg_stat_file``, ``information_schema``,
  ``performance_schema``, ``mysql``, ``sys``, ``pg_catalog``, ``ts_stat``,
  ``ts_rewrite``, ``set_config``, ``pg_ls_waldir``, ``pg_ls_logdir``,
  ``pg_ls_tmpdir``, ``load_extension``
  (case-insensitive, as whole word, also as column name),
- a word starting with ``query_to_xml``, ``table_to_xml``, ``cursor_to_xml``,
  ``database_to_xml``, ``schema_to_xml`` or ``dblink``,

or a protected table (code 1797200602; names are also split at ``$``, the
dollar quoting of PostgreSQL). Literals are not exempt: a condition such as
``color = '#fff'`` or ``title = 'Copy'`` is refused as well.

..  warning::

    With ``allowRawSql``, everybody who can write the configuration of tasks
    (usually administrators and the people who deploy it) can run SQL with the
    database user of TYPO3. The checks above are a safety net, not a complete
    protection: SQL cannot be filtered completely. Use structured options
    (``where`` as map, ``filter``, the lookup of the core) where possible, and
    restrict the grants of the database user of TYPO3 (no ``FILE`` privilege,
    no access to other databases).

..  _persistence-id-map-of-the-core:

ID map of the core
==================

The ID map of the core (``CPSIT\ImportExportCore\Dbal\State\DbalIdMap``) stores
which source record became which target record in the table
``tx_t3importexport_id_map``: namespace, source ID, target ID and the checksum
of the record. Like the queue table below, the table is defined in
``ext_tables.sql`` and created by TYPO3, not by the ``SchemaInstaller`` of the
core; its structure follows ``DbalIdMap::getTables()``, which a functional test
compares (except the collation). The table has no TCA.

On MySQL and MariaDB, the columns ``namespace`` and ``source_id`` have the
binary collation ``utf8mb4_bin``, so source IDs that differ in case, such as
``ABC`` and ``abc``, have their own mappings. ``utf8mb4_bin`` is a PAD SPACE
collation: trailing spaces are ignored, and source IDs that differ only in
trailing spaces (``abc`` and ``abc`` with a trailing space) still share one
mapping. The core uses
``utf8mb4_0900_bin`` (MySQL) or ``utf8mb4_nopad_bin`` (MariaDB) for tables it
creates itself, which compare trailing spaces too; ``ext_tables.sql`` needs one
collation that exists on both servers, and TYPO3 applies a collation only
together with a character set. The source ID is taken from the record as read
from the source, before the pre-processors; if trailing spaces are significant,
the source has to provide distinct IDs. PostgreSQL and SQLite compare the values
byte by byte.

``CPSIT\T3importExport\Dbal\IdMapFactory`` creates the ID map on the connection
the table is mapped to in ``$GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']``
(``Default`` without mapping). It is registered as ``IdMapInterface`` of the
core, so

- the processor stores the target IDs of tasks with the option ``idMap``, and
- ``TargetIdPreProcessor``, ``ResolveReferencePreProcessor`` and
  ``UnchangedRecordFilter`` of the core read them.

See :ref:`ID map and state components <persistence-idmap>` for the options and
an example.

The checkpoints of the core (resuming interrupted tasks) are not stored: the
processor uses the ``NullCheckpointStore`` of the core.

..  _persistence-queue-of-the-core:

Queue of the core
=================

The queue repository of the core
(``CPSIT\ImportExportCore\Dbal\Queue\DbalQueueRepository``) stores its items in
the table ``tx_t3importexport_queue_item``. The table is defined in
``ext_tables.sql`` and created by TYPO3 like any other table of the extension,
not by the ``SchemaInstaller`` of the core. Its structure follows
``DbalQueueRepository::getTables()``; a functional test compares both. The table
has no TCA and is not shown in the backend.

``CPSIT\T3importExport\Dbal\QueueRepositoryFactory`` creates the repository on
the connection the table is mapped to in
``$GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']`` (``Default`` without
mapping). The repository is registered as ``QueueRepositoryInterface`` of the
core.

``DataSourceQueue`` and ``DataTargetQueue`` of the extension use this queue, see
:ref:`Queue <persistence-queue>`. The commands ``t3import-export:queue:status``
and ``t3import-export:queue:release`` show and release the items.

The queue table of earlier versions
(``tx_t3importexport_domain_model_queueitem``) is no longer used. Its TCA, the
model ``Domain\Model\QueueItem`` and ``Domain\Repository\QueueItemRepository``
are removed in 4.0. The table stays defined in ``ext_tables.sql`` through 4.x,
so that the upgrade wizard below can read it; it will be removed in 5.0.

..  _persistence-migrating-the-queue-items-of-earlier-versions:

Migrating the queue items of earlier versions
---------------------------------------------

The upgrade wizard ``t3importExport_queueItemMigration``
(``CPSIT\T3importExport\Upgrades\QueueItemMigration``) copies the items of
``tx_t3importexport_domain_model_queueitem`` into
``tx_t3importexport_queue_item``. Run it after updating the database schema and
before running any task with version 4.0, in the Install Tool (Upgrade > Upgrade
Wizard) or on the command line:

..  code-block:: bash

    vendor/bin/typo3 upgrade:run t3importExport_queueItemMigration

..  list-table::
    :header-rows: 1

    *   - Legacy table
        - Queue table of the core

    *   - ``identifier``
        - ``queue``

    *   - ``data``
        - ``data``: the record ``{"data": "<data>"}`` as JSON

    *   - –
        - ``checksum``: computed by the core for queue and record

    *   - ``status`` 0 (new), 1 (processing)
        - ``status`` 0 (new)

    *   - ``status`` 2 (finished), 3 (failed)
        - ``status`` 2 (finished), 3 (failed)

    *   - other ``status`` values
        - ``status`` 3 (failed)

    *   - ``created_date``
        - ``created_at``

    *   - latest of ``created_date``, ``started_date``, ``finished_date``
        - ``updated_at``

- Items of all statuses are copied. Finished and failed items are kept so that
  the core recognises records that were queued before as duplicates: the
  checksum is the one the core computes when the record ``['data' => <data>]``
  is written into the same queue (``QueueItem::checksum()``). The checksum of
  the legacy table is not used, since the core computes it differently.
- The record is the one the queue source of earlier versions returned (without
  ``uid``), so the data stays a string; it is not decoded.
- Items in processing become new: they were claimed by a run that did not
  finish.
- Items that are already in the queue table of the core (same queue and
  checksum) are not changed. Of several legacy items with the same identifier
  and data, one is copied: a new or processing item is preferred over a finished
  or failed one, then the lowest ``uid``. The wizard reports the number of
  migrated items, of items already in the queue table of the core and of legacy
  duplicates that were not copied.
- Items without identifier and items whose data is not valid UTF-8 (cannot be
  stored as JSON) are skipped; the wizard lists their ``uid``.
- The wizard can be run again (for example after
  ``upgrade:mark:undone t3importExport_queueItemMigration``); it adds only the
  missing items. It does not copy later changes of the status in the legacy
  table to items that were migrated before. It reports an update as necessary as
  long as an item of the legacy table is missing in the queue table of the core.
- The legacy table is read but not changed. If it does not exist, the wizard
  reports that there is nothing to migrate. Both tables are read in batches of
  500 rows and written in chunks of at most 100 rows (and about 1 MB of data) on
  the connections TYPO3 assigns to them (table mapping), which may differ.
- Run the wizard while no import or export task uses the queue, and before
  running tasks with version 4.0.

..  toctree::
    :hidden:
    :titlesonly:
    :glob:

    Persistence/*
