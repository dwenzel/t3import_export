..  _persistence-datasourcecsv:

=============
DataSourceCSV
=============

Reads records from a CSV file, one record per row. Since 4.0 the source of
``cpsit/import-export-core`` is used:

- **component**: ``source.csv@1`` (or **class**:
  ``CPSIT\ImportExportCore\File\DataSourceCSV``)
- Options, messages and errors: see
  `DataSourceCSV <https://cps-it.github.io/import-export-core/Configuration/Components/Sources/DataSourceCSV.html>`__
  in the configuration reference of the core

The file is read row by row, so large files are not held in memory, see
:ref:`Files <persistence-files>`.

Options in TYPO3
================

- ``file`` is a path as described in :ref:`Files <persistence-files-paths>`:
  relative to the public directory, absolute, or an ``EXT:`` path, in the
  allowed directories.
- ``url`` is a URL (http or https) from an
  :ref:`allowed host <persistence-files-urls>`.
- Either ``file`` or ``url`` is required. The other options (``fields``,
  ``header``, ``delimiter``, ``enclosure``, ``escape``, ``encoding``,
  ``strict``, ``recordNumberField``) are those of the core.

Example
=======

..  code-block:: yaml

    source:
      component: source.csv@1
      config:
        file: 'fileadmin/import/news.csv'
        fields: 'title,teaser,date'
        delimiter: ';'
        encoding: 'Windows-1252'

Deprecated class
================

``CPSIT\T3importExport\Persistence\DataSourceCSV`` is deprecated since 4.0 and
extends the class of the core. Replace the class name; the options are the same.
Differences to the class before 4.0: see
:ref:`Deprecations <deprecations-files>`.
