..  _persistence-datasourcexml:

=============
DataSourceXML
=============

Reads records from an XML file, one record per element. Since 4.0 the source of
``cpsit/import-export-core`` is used:

- **component**: ``source.xml@1`` (or **class**:
  ``CPSIT\ImportExportCore\File\DataSourceXML``)
- Options, messages and errors: see
  `DataSourceXML <https://cps-it.github.io/import-export-core/Configuration/Components/Sources/DataSourceXML.html>`__
  in the configuration reference of the core

With ``element``, the file is read element by element, so large files are not
held in memory. With ``expression``, the whole document is loaded and the
records are selected with XPath. See :ref:`Files <persistence-files>`.

How a record element is converted into an array (``@attributes``, child
elements, ``@value``) is described in the reference of the core.

Options in TYPO3
================

- ``file`` is a path as described in :ref:`Files <persistence-files-paths>`:
  relative to the public directory, absolute, or an ``EXT:`` path, in the
  allowed directories.
- ``url`` is a URL (http or https) from an
  :ref:`allowed host <persistence-files-urls>`.
- Either ``file`` or ``url`` is required. The other options (``element``,
  ``expression``, ``namespaces``, ``lists``, ``recordNumberField``) are those
  of the core.

Example
=======

..  code-block:: yaml

    source:
      component: source.xml@1
      config:
        url: 'https://typo3.org/rss.xml'
        element: 'item'
        lists: ['category']

Deprecated class
================

``CPSIT\T3importExport\Persistence\DataSourceXML`` is deprecated since 4.0 and
extends the class of the core. It evaluates a relative ``expression`` relative
to the root element, as before. Differences to the class before 4.0: see
:ref:`Deprecations <deprecations-files>`.
