..  _persistence-datatargetdb:

============
DataTargetDB
============

Writes records into a database table.

Since 4.0, ``DataTargetDB`` is an adapter on ``DataTargetDBAL`` of
``cpsit/import-export-core``. It accepts the options and records of earlier
versions and writes the same rows
(`#132 <https://github.com/dwenzel/t3import_export/issues/132>`__).

..  _persistence-datatargetdb-records:

Records
=======

- A record with a non-empty field ``__identity`` updates the row whose ``uid``
  is the value of ``__identity``. ``__identity`` is not written as a column. If
  there is no such row, nothing is written, as before 4.0.
- Other records are inserted. An empty ``__identity`` (``''``, ``0``, ``'0'``,
  ``null``) is removed before the record is inserted.
- A record with ``__identity`` and the same ``uid`` updates the row as well. A
  record with ``__identity`` and another ``uid`` changes the ``uid`` of the row;
  this is done by a fallback with the connection of TYPO3 and is deprecated, see
  :ref:`Deprecations <deprecations-records-of-datatargetdb>`.
- The fields of a record are written as they are. The target does not use the
  DataHandler: ``pid``, ``tstamp``, ``crdate`` and other system fields are not
  set, the reference index and caches are not updated, and no hooks are called,
  as before 4.0. Set the fields you need in the record, e.g. with a
  pre-processor.
- Values must be scalar or ``null``, except arrays in JSON columns and
  ``DateTime`` objects in date and time columns (as the Doctrine type of the
  column expects), which are converted and written as before 4.0. Other arrays
  and objects are rejected. Field names must be plain names (letters, digits,
  underscore). Values are passed to the database as parameters.
- Values are converted to the types of their columns, as the connection of TYPO3
  did before 4.0: e.g. ``''`` and ``'2.5'`` become ``0`` and ``2`` in an integer
  column, ``false`` becomes ``''`` in a string column. Field names are matched
  with the columns in their case, as before; the ``uid`` taken from
  ``__identity`` is not converted.
- With an ID map (``idMap`` of the task), the processor asks for the ``uid`` of
  each written record; it gets it for inserted and updated records, also with
  ``unsetKeys`` and for equal records of one batch (core 0.12). A record skipped by ``skip`` is counted as skipped and gets no
  mapping (since core 0.8; before, the task failed with a ``LogicException``,
  code 1796600002). See :ref:`ID map and state components <persistence-idmap>`
  for updating the records of earlier runs.

Configuration
=============

Required
--------

- **component** (or **class**) *DataTargetDB*: the short name, or the class name
  ``CPSIT\T3importExport\Persistence\DataTargetDB``
- **config.table** *string* table name, a plain name (letters, digits,
  underscore), optionally with schema (``schema.table``)

Optional
--------

..  list-table::
    :header-rows: 1

    *   - property
        - type
        - description

    *   - **config.unsetKeys**
        - string
        - comma separated list of fields that are removed from each record before
          it is written

    *   - **config.allowedFields**
        - list or string
        - fields that may be written, as list or comma-separated string. Other
          fields of a record are left out; ``persistAll()`` logs one notice per
          table (1797200401) with the left out fields and the number of
          records. ``__identity`` is handled as described above, and in
          mode ``update-only`` ``idField`` and ``targetIdField`` are kept to
          find the row. List the ``key`` fields if you use ``key``. Default: all
          fields are written. Recommended, see
          :ref:`below <persistence-datatargetdb-restricting-records>`

    *   - **config.ignoreIdentity**
        - boolean
        - ignore ``__identity`` of the records: they are inserted (or updated by
          ``key``) and do not update the row with this ``uid``. Default:
          ``false``. Recommended if the records come from external data, see
          :ref:`below <persistence-datatargetdb-restricting-records>`

    *   - **config.skip.ifEmpty.field**
        - string
        - a record is not written if this field is empty

    *   - **config.skip.ifNotEmpty.field**
        - string
        - a record is not written if this field is not empty

    *   - **config.connection**
        - string
        - name of the connection in
          ``$GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']``; default: the
          connection of the table mapping, see below

    *   - **config.disable**
        -
        - disables the target for a record, see
          :ref:`Components <component-disable-components>`

The options ``key``, ``idField``, ``mode`` (``upsert`` or ``update-only``) and
``targetIdField`` are those of ``DataTargetDBAL``, described in the
configuration reference of the core:
`DataTargetDBAL <https://cps-it.github.io/import-export-core/Configuration/Components/Targets/DataTargetDBAL.html>`__.
In this adapter, ``idField`` defaults to ``uid``, and ``key`` applies only to
records without ``__identity``: a record with the same values in the ``key``
fields updates the row, other records are inserted; without ``key``, records
without ``__identity`` are inserted. See below for mode ``update-only``.

``persist()`` returns ``false`` for a record that is not written (``skip``, or
in mode ``update-only`` a record without target ID or row) and ``true`` for a
record that is inserted or updated. Since core 0.8, the processor counts the
records for which it returns ``false`` as skipped; they are not collected in the
result and get no ID mapping.

The options ``identifier`` (in ``config``), ``pid``, ``mode`` and
``updateField`` were shown in examples of the documentation but never had an
effect. They are still ignored; ``identifier`` and values of ``mode`` other than
``upsert`` and ``update-only`` (the modes of the core since 0.8) write a message
to the deprecation log, since they will not be accepted in 5.0.

In mode ``update-only`` of the core:

- the row is found by ``targetIdField`` (default: ``idField``, i.e. ``uid``) of
  the record. ``unsetKeys`` does not remove ``idField`` and ``targetIdField``;
  the core leaves both out of the ``UPDATE`` anyway.
- ``__identity`` is ignored and removed from the record; it does not select the
  row and does not change the ``uid``.
- ``key`` may only be empty or ``[uid]`` (the ``idField``), and must be empty
  with ``targetIdField``.

..  _persistence-datatargetdb-restricting-records:

Restricting what records write
------------------------------

The fields of a record become columns, and ``__identity`` selects the row to
update. If the records come from external data (files, URLs, other databases),
restrict what they can write:

- ``allowedFields`` lists the fields the task writes; other fields of a record
  are not written.
- ``ignoreIdentity: true`` lets the records only insert rows (or update rows by
  ``key``), not update a row selected by ``__identity`` of the data.

Both options are not set by default, so existing tasks write as before. They
are options of ``DataTargetDB`` (``component: DataTargetDB``) only; the core
target ``target.database@1`` (``DataTargetDBAL``) does not have them. Since the
target writes without the DataHandler, the access rights of backend users and
the checks of the DataHandler do not apply, so the table should be one the task
is meant to write. Protected tables, such as ``be_users``, are refused by
``DataTargetDB``, see :ref:`Protected tables <persistence-protected-tables>`.

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          target:
            component: DataTargetDB
            config:
              table: tx_myext_record
              key: [import_id]
              allowedFields: [import_id, pid, title, description]
              ignoreIdentity: true

..  _persistence-datatargetdb-database-connection:

Database connection
-------------------

- ``connection`` names a connection in
  ``$GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']``. ``default`` stands for
  ``Default``. A connection that is not configured throws a
  ``MissingResourceException`` (code 1795351767).
- Without ``connection``, the connection that the table is mapped to in
  ``$GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']`` is used (``Default``
  without mapping), as before 4.0.

Batches and transactions
------------------------

The processor writes the records of a task in batches (100 records by default).
The rows of a batch are written in one transaction on each connection used:

- After each batch, the transaction is committed (``flushBatch()``); the last
  batch is committed by ``persistAll()``.
- If the task fails, the processor calls ``fail()``: the transaction of the
  current batch is rolled back. Rows of batches committed before stay in the
  table. Before 4.0, each row was committed when it was written, so the rows of
  the failed batch written before the error stayed in the table.
- A second ``fail()``, and ``persistAll()`` or ``flushBatch()`` after
  ``fail()``, do nothing.
- Code that calls ``persist()`` itself must call ``persistAll()`` (or
  ``flushBatch()``) afterwards; otherwise the rows are not committed.
- Other components that write on the same connection during a batch join its
  transaction and are rolled back with it, e.g. the ``sys_file_reference`` rows
  of ``GenerateFileReference`` or log entries in a table of that connection.
  Files written to disk stay.

Queue items of ``DataSourceQueue`` are marked as failed after the rollback, also
if the queue table uses the same connection, when the task runs with
``TransferService`` (commands and backend modules).

Errors
------

- An invalid configuration throws an ``InvalidConfigurationException`` (code
  1796600001). ``isConfigurationValid()`` returns false in these cases, so the
  task cannot be created: ``table`` is missing, is not a string or not a plain
  name; ``unsetKeys`` is not a string; ``skip`` is invalid; ``connection`` is
  empty; ``key`` is not a list of field names; ``idField`` is not a plain name;
  ``allowedFields`` is empty or not a list of names or a string;
  ``ignoreIdentity`` is not a boolean (an array or object; other scalar values
  are read as boolean).
- A record that cannot be written throws a ``PersistenceException`` (code
  1647701464), as before 4.0: an unknown field, an SQL error, and since 4.0 also
  a field name that is not a plain name, a value that is not scalar or ``null``
  and an empty record. The original exception is the previous exception.

Examples
========

Simple
------

Write records into the table ``tt_content``:

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          target:
            component: DataTargetDB
            config:
              table: tt_content

Remove fields
-------------

Remove the fields ``foo`` and ``bar`` of each record before it is written:

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          target:
            component: DataTargetDB
            config:
              table: tt_content
              unsetKeys: foo,bar

Skip records
------------

Skip a record if its field ``foo`` is not empty:

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          target:
            component: DataTargetDB
            config:
              table: tt_content
              skip:
                ifNotEmpty:
                  field: foo

Skip a record if its field ``foo`` is empty:

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          target:
            component: DataTargetDB
            config:
              table: tt_content
              skip:
                ifEmpty:
                  field: foo

Update by an import ID
----------------------

Update the row with the same ``import_source`` and ``import_id``, or insert the
record if there is none:

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          target:
            component: DataTargetDB
            config:
              table: tx_myext_record
              connection: Legacy
              key: [import_source, import_id]
