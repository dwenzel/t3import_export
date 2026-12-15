..  _components-preprocessors-look-up-db:

========
LookUpDB
========

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``processor.lookup-db@1``
        - ``CPSIT\T3importExport\Component\PreProcessor\LookUpDB``

The LookUpDB PreProcessor gets a value from the source record, creates a sql
lookup query and sets a new value based on the lookup result to the processed
record.

``LookUpDB`` is deprecated since 4.5 and will be removed in 5.0
(`#235 <https://github.com/dwenzel/t3import_export/issues/235>`__). Use the
pre-processor ``processor.lookup@1`` of the core, see
:ref:`Migration to the core lookup <components-preprocessors-look-up-db-core-lookup>`.
It writes a message to the deprecation log and works as before. Configurations
with features that the core lookup does not have yet (joins, ``groupBy``, SQL in
``fields`` or ``orderBy``, ``childRecords``) can keep using ``LookUpDB`` until
5.0.

..  note::

    Options with SQL text need ``allowRawSql``, see
    :ref:`SQL in task configuration <persistence-raw-sql>`.

Example
-------

..  code-block:: yaml

    preProcessors:
      - component: processor.lookup-db@1
        config:
          # the field of the processed record that gets the result
          targetField: target_fieldname
          select:
            # the database table where we want to look for an entry
            table: lookup_tablename
            # the columns we like to use as result of the lookup
            fields: uid
            where:
              AND:
                # compare the column title of the lookup table with a value
                condition: "title="
                # the field of the source record whose value is compared
                value: source_fieldname
            singleRow: true
          fields:
            # map the column uid of the lookup row to a field of the record
            uid:
              mapTo: target_fieldname

Options
-------

..  list-table::
    :header-rows: 1

    *   - option
        - description

    *   - ``targetField``
        - Field of the record for the result (required). Without ``singleRow`` it
          gets a list of the mapped rows.

    *   - ``select.table``
        - Table to look in (required)

    *   - ``select.fields``
        - Columns to read, comma separated, default ``*``

    *   - ``select.where``
        - Constraints ``AND``, ``OR`` and ``IN``, see below

    *   - ``select.groupBy``, ``select.orderBy``, ``select.limit``
        - SQL parts of the query

    *   - ``select.alias``, ``select.join``
        - Alias of ``select.table``, and an inner join with ``table``, ``alias``
          and ``condition`` (SQL)

    *   - ``select.type``
        - ``select`` (default) or ``selectJoin``; ``selectJoin`` adds a left join
          from ``select.leftJoin`` with ``fromAlias`` (alias of ``select.table``),
          ``table``, ``alias`` and ``condition`` (SQL)

    *   - ``select.singleRow``
        - Use only the first row; its mapped columns are set in the record itself

    *   - ``fields.<column>.mapTo``
        - Field that gets the value of the column

    *   - ``childRecords``
        - Field with a list of child records; the lookup is done for each child
          record instead of the record

``select.alias`` is the alias of ``select.table`` only with the type ``select``.
With ``selectJoin``, the alias of ``select.table`` is ``leftJoin.fromAlias``,
while ``join`` still joins from ``select.alias`` (or the table name). If you
combine ``selectJoin`` with ``join``, set ``select.alias`` to the value of
``leftJoin.fromAlias``.

``condition`` of ``AND`` and ``OR`` is SQL; the value of the record field
``value`` (with an optional ``prefix``) is quoted and appended to it. The query
uses the connection that ``select.table`` is mapped to and does not apply the
restrictions of TYPO3 (``deleted``, ``hidden``). The configuration must come
from trusted sources.

Constraints
-----------

``select.where`` accepts the keys ``AND``, ``OR`` and ``IN``, each once. The
constraints are joined in the order of the configuration, without parentheses;
``IN`` is joined with ``AND``. SQL evaluates ``AND`` before ``OR``: the keys
``IN``, ``AND``, ``OR`` result in ``field IN (...) AND a OR b``, which matches
``(field IN (...) AND a) OR b``.

IN constraint
-------------

``IN`` looks for rows whose column ``field`` has one of the values of the record
field ``values.field`` (an array). An optional ``values.prefix`` is put in front
of each value.

..  code-block:: yaml

    preProcessors:
      - component: processor.lookup-db@1
        config:
          targetField: categories
          select:
            table: sys_category
            fields: uid
            where:
              IN:
                field: title
                keepOrder: 1
                values:
                  field: categoryTitles
          fields:
            uid:
              mapTo: uid

- An empty array of values matches nothing. Without an ``OR`` constraint no
  query is run and the record gets no result.
- With ``keepOrder`` the rows are returned in the order of the values. The rows
  are sorted in PHP after the query, so this works on all databases. Values are
  compared case-insensitively and without trailing spaces. Rows whose value is
  not in the list come last. ``limit`` and ``singleRow`` are applied after
  sorting.
- ``keepOrder`` has no effect if ``groupBy`` is set.

Empty result
------------

If the query returns no rows, the target field is removed from the record. A
target field that was not in the record is not set.

..  _components-preprocessors-look-up-db-core-lookup:

Migration to the core lookup
----------------------------

The core pre-processor ``processor.lookup@1``
(``CPSIT\ImportExportCore\Dbal\LookupPreProcessor``, since
``cpsit/import-export-core`` 0.9, extended in 0.11) replaces ``LookUpDB``. Its
options are described in
`LookupPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/LookupPreProcessor.html>`__
in the configuration reference of the core. Values of the record are passed as
parameters, not as SQL, and the configuration has no SQL.

..  list-table::
    :header-rows: 1

    *   - ``LookUpDB``
        - ``processor.lookup@1``

    *   - ``select.table``
        - ``table``; set ``connection`` if the table is mapped to another
          connection than ``Default`` (see below)

    *   - ``AND`` with ``condition: "column="`` and ``value``
        - ``match: {column: field}``

    *   - ``prefix`` of ``AND``
        - ``match: {column: {field: <field>, prefix: <prefix>}}``

    *   - other operators in ``condition`` (``<``, ``>``, ``<>``, ``LIKE``, ...)
          with a value of the record
        - ``match: {column: {field: <field>, op: <op>}}`` with ``=``, ``<>``,
          ``<``, ``<=``, ``>``, ``>=``, ``like``, ``notLike``, ``in``, ``notIn``

    *   - SQL conditions on constants (``deleted=0``, ``hidden=0``)
        - ``values: {deleted: 0, hidden: 0}``

    *   - SQL conditions on constants with other operators, ``OR``, ``IS NULL``,
          ``NOT``, the current time
        - ``filter`` with comparisons, ``isNull``/``isNotNull``, the groups
          ``all``, ``any`` and ``not``, and ``{date: P0D}`` for the current time

    *   - ``IN`` with ``values.field`` (and ``values.prefix``)
        - ``match: {column: {field: <field>, op: in, prefix: <prefix>}}``

    *   - ``keepOrder`` of ``IN``
        - ``keepOrder: true`` in the ``in`` entry of ``match``

    *   - ``select.fields`` and ``fields.<column>.mapTo``
        - ``columns``: a column name is written to ``prefix`` + column name, a map
          ``{column, field}`` to ``field``; a column may be written to several
          fields

    *   - ``select.singleRow``
        - default: the first row is copied into the record

    *   - without ``select.singleRow``: list of rows in ``targetField``
        - ``multiple: {field: <targetField>}``

    *   - ``select.limit``
        - ``multiple.limit``; without ``multiple`` one row is read

    *   - ``select.orderBy`` (column names)
        - ``orderBy: {column: ASC|DESC}``

    *   - empty result: ``targetField`` is removed
        - ``onMissing: remove`` (removes the fields of ``columns``, or the field of
          ``multiple``); ``keep`` (default) leaves the record unchanged, ``fail``
          lets the task fail

Single row
~~~~~~~~~~

Before:

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.lookup-db@1
        config:
          targetField: category_uid
          select:
            table: sys_category
            fields: uid,title
            where:
              AND:
                condition: "deleted=0 AND import_id="
                prefix: "category_"
                value: category_import_id
            orderBy: uid DESC
            singleRow: true
          fields:
            uid:
              mapTo: category_uid
            title:
              mapTo: category_name

After:

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.lookup@1
        config:
          table: sys_category
          connection: Default
          match:
            import_id:
              field: category_import_id
              prefix: "category_"
          values:
            deleted: 0
          columns:
            - { column: uid, field: category_uid }
            - { column: title, field: category_name }
          orderBy:
            uid: DESC
          onMissing: remove

With ``onMissing: remove``, both ``category_uid`` and ``category_name`` are
removed if no row is found; ``LookUpDB`` removes only ``targetField``
(``category_uid``). Use ``onMissing: keep`` and the rules of
``processor.value-rules@1`` if only one field should be removed.

Several rows in the order of a list (IN)
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

Before:

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.lookup-db@1
        config:
          targetField: pages
          select:
            table: pages
            fields: uid,title
            where:
              IN:
                field: uid
                keepOrder: 1
                values:
                  field: pageIds
            limit: 10
          fields:
            uid:
              mapTo: id
            title:
              mapTo: title

After:

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.lookup@1
        config:
          table: pages
          connection: Default
          match:
            uid:
              field: pageIds
              op: in
              keepOrder: true
          columns:
            - { column: uid, field: id }
            - title
          multiple:
            field: pages
            limit: 10
          onMissing: remove

The record ``['pageIds' => ['3', '7', '2']]`` gets
``'pages' => [['id' => 3, 'title' => '...'], ['id' => 7, ...], ['id' => 2, ...]]``.
Values without a row are left out. Without any row (also for an empty list),
``pages`` is removed from the record, as with ``LookUpDB``.

OR and other operators
~~~~~~~~~~~~~~~~~~~~~~

Conditions on constants go into ``filter``; values of the record can only be
compared in ``match``, whose entries are combined with AND.

Before:

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.lookup-db@1
        config:
          targetField: event_uid
          select:
            table: tx_events_event
            fields: uid
            where:
              AND:
                condition: "(status='published' OR status='archived') AND begin>"
                value: date
            orderBy: begin ASC
            singleRow: true
          fields:
            uid:
              mapTo: event_uid

After:

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.lookup@1
        config:
          table: tx_events_event
          connection: Default
          match:
            begin:
              field: date
              op: '>'
          filter:
            any:
              - { field: status, op: '=', value: published }
              - { field: status, op: '=', value: archived }
          columns:
            - { column: uid, field: event_uid }
          orderBy:
            begin: ASC
          onMissing: remove

``filter: {field: status, op: in, value: [published, archived]}`` is the same
condition in short form.

Differences
~~~~~~~~~~~

*   ``LookUpDB`` uses the connection that ``select.table`` is mapped to in
    ``$GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']``. The core lookup does
    not read the table mapping: without ``connection`` it uses ``Default``. Set
    ``connection`` for a table on another connection, see
    :ref:`Database components of the core <persistence-database-components-of-the-core>`.
*   If a field of ``match`` is missing, ``null`` or ``''``, the core lookup runs
    no query and applies ``onMissing``. ``LookUpDB`` runs the query with ``''``
    (with ``prefix`` of ``AND``: with the prefix alone) and can find a row
    whose column has this value; a missing field gives the same query and a PHP
    warning.
*   ``LookUpDB`` passes the value as quoted string. The core lookup passes
    values with the type of the column: a string of digits (e.g. ``'42'``) is
    passed as integer for an integer column, an integer as string for a string
    column.
*   ``LookUpDB`` sorts the rows of ``keepOrder`` in PHP and compares the values
    case-insensitively and without trailing spaces. The core lookup sorts in
    the query (``ORDER BY CASE``); the values are compared by the database.
    ``limit`` (``multiple.limit``) applies after sorting in both. For values
    such as ``'03'`` and an integer column, the database compares numerically
    (on MySQL and MariaDB ``'03'`` sorts the row ``3``), while ``LookUpDB``
    compared the strings and moved the row to the end.
*   With ``IN``, ``LookUpDB`` changes nothing if the field of the record is not
    an array. The core lookup uses a single integer or string as a list with
    one value.
*   Neither applies the restrictions of TYPO3 (``deleted``, ``hidden``, start
    and end time); state them in ``values`` and ``filter``, see the
    :ref:`migration of SetL10nParent <components-postprocessors-setl10nparent-migration>`.
*   ``LIKE`` patterns in ``match`` are not escaped: ``%`` and ``_`` in the
    value of the record are wildcards, as in ``LookUpDB``.

No equivalent in the core yet
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

These configurations can keep using ``LookUpDB`` until 5.0:

*   joins (``join``, ``type: selectJoin`` with ``leftJoin``, ``alias``),
*   ``groupBy``,
*   SQL in ``fields`` (e.g. ``COUNT(*)``, functions) and in ``orderBy``,
*   ``childRecords`` (a lookup for each element of a list of child records),
*   ``OR`` with values of the record (``filter`` accepts constants only),
*   the connection from the TYPO3 table mapping (set ``connection``
    explicitly instead).
