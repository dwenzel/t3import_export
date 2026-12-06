..  _persistence-idmap:

===========================
ID map and state components
===========================

The ID map records which source record became which target record. With it, a
task that runs repeatedly can update the records of earlier runs instead of
inserting them again, skip records that did not change, and replace IDs of the
source with the IDs of imported records.

Since 4.0 the ID map of ``cpsit/import-export-core`` is stored in the table
``tx_t3importexport_id_map``, see
:ref:`Persistence <persistence-id-map-of-the-core>`. The processor and the
components below get this ID map; nothing has to be configured besides the task.

The core describes the ID map and the task option ``idMap`` in
`ID map <https://cps-it.github.io/import-export-core/Developer/State.html#id-map>`__
and
`Incremental mode <https://cps-it.github.io/import-export-core/Developer/State.html#incremental-mode>`__,
and the options of the components below in its configuration reference. This
page lists what is specific to the extension.

Recording the target IDs
========================

With the task option ``idMap``, the processor stores a mapping for each written
record:

..  code-block:: yaml

    idMap:
      namespace: pages          # e.g. a table or entity type
      sourceIdField: uid        # field of the source record holding its ID
      targetIdField: __identity # optional: field in which TargetIdPreProcessor sets the target ID

``namespace`` and ``sourceIdField`` are required; ``targetIdField`` is the
field in which ``TargetIdPreProcessor`` sets the target ID, if it is not
``sourceIdField``. See
`ID map <https://cps-it.github.io/import-export-core/Developer/State.html#id-map>`__
for the checksum, the batches and the errors.

- The target ID is the one the target reports (``IdentifyingTargetInterface``):
  the ``uid`` for ``DataTargetDB``, the value of ``idField`` for
  ``DataTargetDBAL``. Since core 0.12, the target identifies a record by the
  position of its ``persist()`` call in the batch, so equal records of one
  batch, e.g. two new records, get the IDs of their own rows.
- Records that the target did not write (``persist()`` returns ``false``, e.g. a
  record skipped by ``skip`` of ``DataTargetDB``) get no mapping and are counted
  as skipped (core 0.8). Before, ``skip`` failed the task with a
  ``LogicException`` (code 1796600002), see
  :ref:`DataTargetDB <persistence-datatargetdb-records>`.

TargetIdPreProcessor
====================

Updates records written by an earlier run: sets the target ID of the source
record in ``targetIdField``. If there is no mapping, ``targetIdField`` is
removed, so the target inserts the record.

- **component**: ``processor.target-id@1`` (or **class**:
  ``CPSIT\ImportExportCore\State\Component\TargetIdPreProcessor``)
- **key in the task**: ``preProcessors``

Options:
`TargetIdPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/TargetIdPreProcessor.html>`__
in the configuration reference of the core.

With ``DataTargetDB``, set the target ID in ``__identity``: the target updates
the row with this ``uid``, and inserts records without ``__identity``. Remove
the ``uid`` of the source with ``unsetKeys``.

With ``DataTargetDBAL``, the target ID can be set in ``uid`` itself (the default
of ``targetIdField``, if ``sourceIdField`` is ``uid``); the target updates by
``key: [uid]``.

ResolveReferencePreProcessor
============================

Replaces source IDs in a field with the target IDs of the ID map, e.g. the
parent of a record or the categories of a record imported by another task.

- **component**: ``processor.resolve-reference@1`` (or **class**:
  ``CPSIT\ImportExportCore\State\Component\ResolveReferencePreProcessor``)
- **key in the task**: ``preProcessors``

Options, and what happens with IDs without mapping (``onMissing``) and with
empty values:
`ResolveReferencePreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/ResolveReferencePreProcessor.html>`__
in the configuration reference of the core.

UnchangedRecordFilter
=====================

Skips records that were written before and did not change since: the ID map
holds a mapping for the source ID, and its checksum equals the checksum of the
record after the pre-processors.

- **component**: ``filter.unchanged@1`` (or **class**:
  ``CPSIT\ImportExportCore\State\Component\UnchangedRecordFilter``)
- **key in the task**: ``filters``

Options:
`UnchangedRecordFilter <https://cps-it.github.io/import-export-core/Configuration/Components/Filters/UnchangedRecordFilter.html>`__
in the configuration reference of the core. ``targetIdField`` is required if
``TargetIdPreProcessor`` sets the target ID in another field, e.g.
``__identity`` for ``DataTargetDB``; otherwise the records are written again in
every run.

- The filter runs after the pre-processors, so values that pre-processors add
  are part of the checksum. Changes of converters, post-processors or of the
  target configuration are not detected: after changing them, run the task once
  without the filter.
- Changes of the records in TYPO3 are not detected either: a record changed in
  the backend is not written again as long as its source record does not change.
- The ID map is read and written per record: a task with ``idMap``,
  ``TargetIdPreProcessor`` and ``UnchangedRecordFilter`` needs about four
  queries per written record (two ``get()``, and ``set()`` with ``has()`` and an
  insert or update), besides the queries of the target.

Example
=======

Pages of a legacy database are imported as categories, then content elements as
categories below the category of their page. A second run updates the categories
and writes only changed records.

..  code-block:: yaml

    tasks:
      pagesToCategories:
        source:
          class: CPSIT\T3importExport\Persistence\DataSourceDB
          config:
            table: pages
            connection: Legacy
            fields: uid,title
        idMap:
          namespace: legacy_pages
          sourceIdField: uid
          targetIdField: __identity
        preProcessors:
          10:
            component: processor.target-id@1
            config:
              namespace: legacy_pages
              sourceIdField: uid
              targetIdField: __identity
        filters:
          10:
            component: filter.unchanged@1
            config:
              namespace: legacy_pages
              sourceIdField: uid
              targetIdField: __identity
        target:
          class: CPSIT\T3importExport\Persistence\DataTargetDB
          config:
            table: sys_category
            unsetKeys: uid

      contentToCategories:
        source:
          class: CPSIT\T3importExport\Persistence\DataSourceDB
          config:
            table: tt_content
            connection: Legacy
            fields: uid,pid,header
        idMap:
          namespace: legacy_content
          sourceIdField: uid
          targetIdField: __identity
        preProcessors:
          10:
            component: processor.value-rules@1
            config:
              rules:
                - {rule: rename, field: title, from: header}
                - {rule: rename, field: parent, from: pid}
          20:
            component: processor.resolve-reference@1
            config:
              field: parent
              namespace: legacy_pages
          30:
            component: processor.target-id@1
            config:
              namespace: legacy_content
              sourceIdField: uid
              targetIdField: __identity
        target:
          class: CPSIT\T3importExport\Persistence\DataTargetDB
          config:
            table: sys_category
            unsetKeys: uid

Run both tasks in one set, or ``pagesToCategories`` first.

Removing mappings
=================

The extension has no command to remove mappings. To import the records of a
namespace again as new records, delete its rows from the table, e.g.

..  code-block:: sql

    DELETE FROM tx_t3importexport_id_map WHERE namespace = 'legacy_pages';

Mappings of rows deleted from the target table are not removed;
``TargetIdPreProcessor`` then sets the ``uid`` of a row that does not exist, and
``DataTargetDB`` writes nothing for the record, as for any ``__identity``
without row. To insert the record again, delete its mapping:

..  code-block:: sql

    DELETE FROM tx_t3importexport_id_map
    WHERE namespace = 'legacy_pages' AND source_id = '42';

Rows marked as deleted in TYPO3 (``deleted = 1``) still exist: they are updated,
but stay deleted, unless the record sets ``deleted``.

Case of source IDs
==================

On MySQL and MariaDB, the columns ``namespace`` and ``source_id`` have the
binary collation ``utf8mb4_bin``, so source IDs that differ in case, such as
``ABC`` and ``abc``, have their own mappings. ``utf8mb4_bin`` is a PAD SPACE
collation: trailing spaces are ignored, so ``abc`` and ``abc`` with a trailing
space share one mapping. The core uses ``utf8mb4_0900_bin`` (MySQL) or
``utf8mb4_nopad_bin`` (MariaDB) for tables it creates itself, which compare
trailing spaces too. PostgreSQL and SQLite compare the values byte by byte. See
:ref:`ID map of the core <persistence-id-map-of-the-core>`.
