..  _persistence-datatargetcsv:

=============
DataTargetCSV
=============

Writes records into a CSV file, one row per record. Since 4.0 the target of
``cpsit/import-export-core`` is used:

- **component**: ``target.csv@1`` (or **class**:
  ``CPSIT\ImportExportCore\File\DataTargetCSV``)
- Options:
  `core reference <https://github.com/CPS-IT/import-export-core/blob/main/Documentation/Configuration/Components.md#datatargetcsv>`__

The file is created, or replaced, when the first record is written. Missing
directories are created.

The file must be in one of the allowed directories (``fileDirectories``) and its
name must be allowed for written files: names with ``?``, ``#``, ``:`` or
control characters, names ending in a dot or space and server configuration
files are refused, see
:ref:`Names of written files <persistence-files-names-of-written-files>`. The
target throws a ``PersistenceException`` (code 1795200702 of the core) whose
previous exception has the code 1795400103 (name rules of the extension) or
1795300103 (``fileDenyPattern`` and allowed file extensions of TYPO3).

Options
=======

..  list-table::
    :header-rows: 1

    *   - Option
        - Type
        - Default
        - Description

    *   - ``file``
        - string
        - –
        - Path of the file, see :ref:`Files <persistence-files-paths>`

    *   - ``fields``
        - list or comma-separated string
        - fields of the first record
        - Fields to write, in this order

    *   - ``header``
        - bool
        - true
        - Writes the field names in the first row

    *   - ``delimiter``
        - char
        - ``,``
        -

    *   - ``enclosure``
        - char
        - ``"``
        -

    *   - ``escape``
        - char
        - ``\``
        - ``''`` for none

    *   - ``bom``
        - bool
        - false
        - Starts the file with a UTF-8 byte order mark, e.g. for spreadsheet
          applications

Example
=======

..  code-block:: yaml

    target:
      component: target.csv@1
      config:
        file: 'fileadmin/export/news.csv'
        fields: 'uid,title,datetime'
        delimiter: ';'
        bom: true

Deprecated class
================

``CPSIT\T3importExport\Persistence\DataTargetCSV`` is deprecated since 4.0 and
extends the class of the core. It keeps the defaults of the class before 4.0:
``bom: true``, and ``header`` only with ``fields``. When replacing the class,
set these options if the file must not change. See
:ref:`Deprecations <deprecations-files>`.
