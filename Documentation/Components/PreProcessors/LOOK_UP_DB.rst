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

LookUpDB and the core lookup
----------------------------

Since ``cpsit/import-export-core`` 0.9, the core has the pre-processor
``processor.lookup@1`` (``CPSIT\ImportExportCore\Dbal\LookupPreProcessor``),
see
`LookupPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/LookupPreProcessor.html>`__
in the configuration reference of the core. It reads one row per record, found
by equality conditions combined with AND, and copies selected columns into the
record. ``LookUpDB`` is not deprecated: the core lookup covers only a part of
its configurations
(`#235 <https://github.com/dwenzel/t3import_export/issues/235>`__).

A ``LookUpDB`` configuration can be written with ``processor.lookup@1`` if

*   it uses ``singleRow``,
*   its ``where`` has only an ``AND`` constraint whose ``condition`` compares
    columns with ``=``: one column with the value of a record field
    (``value``, without ``prefix``) and optionally further columns with
    constants,
*   it uses neither ``IN``, ``OR``, ``join``, ``leftJoin``, ``groupBy`` nor
    ``childRecords``, and ``orderBy`` names columns only,
*   the fields in ``mapTo`` are the names of the columns, all with the same
    prefix.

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
                value: category_import_id
            orderBy: uid DESC
            singleRow: true
          fields:
            uid:
              mapTo: category_uid
            title:
              mapTo: category_title

After:

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.lookup@1
        config:
          table: sys_category
          match:
            import_id: category_import_id
          values:
            deleted: 0
          columns: [uid, title]
          prefix: category_
          orderBy:
            uid: DESC

Differences to keep in mind:

*   If no row is found, ``LookUpDB`` removes ``targetField`` from the record;
    ``processor.lookup@1`` leaves the record unchanged (``onMissing: keep``) or
    lets the task fail (``onMissing: fail``).
*   If the field of the record is empty (``null`` or ``''``), ``LookUpDB``
    runs the query with ``''`` and can find a row whose column is empty; a
    missing field gives the same query and a PHP warning. The core lookup runs
    no query if a ``match`` field is missing, ``null`` or ``''``: the record is
    kept unchanged, or with ``onMissing: fail`` an exception (code 1794700041)
    lets the task fail.
*   ``LookUpDB`` uses the connection that ``select.table`` is mapped to in
    ``$GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']``. The core lookup does
    not read the table mapping: set ``connection`` for a table on another
    connection, see
    :ref:`Database components of the core <persistence-database-components-of-the-core>`.
*   ``LookUpDB`` passes the value as quoted string and compares strings. The
    core lookup passes a string of digits without leading zeros (e.g.
    ``'42'``) as integer, other values as they are. On MySQL and MariaDB, an
    integer compared with a string column (e.g. ``import_id`` of type
    ``varchar``) is compared as number: the value ``'42'`` also matches rows
    with ``'042'`` or ``' 42'``, and an index on the column cannot be used. See
    `core#226 <https://github.com/CPS-IT/import-export-core/issues/226>`__.
*   Neither applies the restrictions of TYPO3 (``deleted``, ``hidden``); state
    them in ``values``, e.g. ``deleted: 0``. Conditions on start and end time
    cannot be written, since only equality is supported.
*   A value with a prefix (``prefix`` of ``AND``) can be prepared in a field of
    its own before the lookup, e.g. with the rules ``copy`` and ``wrap`` of
    ``processor.value-rules@1``. Fields with other names than prefix and column
    name can be set after the lookup with the rules ``copy`` and ``remove``.

Configurations with several rows (without ``singleRow``), ``IN`` (with
``keepOrder``), ``OR``, operators other than ``=``, joins, ``groupBy``, SQL in
``fields`` or ``orderBy`` and ``childRecords`` have no replacement in the core
yet.
