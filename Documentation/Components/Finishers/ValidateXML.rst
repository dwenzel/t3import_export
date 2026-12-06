..  _components-finishers-validatexml:

===================
ValidateXMLFinisher
===================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``finisher.validate-xml@1``
        - ``CPSIT\ImportExportCore\File\ValidateXMLFinisher``

Validates an XML file after the task, e.g. the file written by the target, and
optionally against an XML schema (XSD). The finisher does **not** stop the task
or change the file if the validation fails. Instead a message is logged.

The options, the validation, the messages and the exceptions are described in
the configuration reference of the core:
`ValidateXMLFinisher <https://cps-it.github.io/import-export-core/Configuration/Components/Finishers/ValidateXMLFinisher.html>`__.

Use ``CPSIT\ImportExportCore\File\ValidateXMLFinisher`` of
``cpsit/import-export-core``. The finisher of the extension,
``CPSIT\T3importExport\Component\Finisher\ValidateXML``, is deprecated since 4.0
and will be removed in 5.0, see
:ref:`Deprecations <deprecations-xml-components>`.

Examples
========

Validate XML from file
----------------------

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          finishers:
            10:
              component: finisher.validate-xml@1
              config:
                file: fileadmin/foo/bar/Export.xml
                schema:
                  file: EXT:my_extension/Resources/Private/Schema/Export.xsd

Validate XML from URL
---------------------

The host must be in the allowed hosts (see :ref:`Files <persistence-files>`).

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          finishers:
            10:
              component: finisher.validate-xml@1
              config:
                url: https://typo3.org/xml-feeds/rss.xml

Files and schemas in TYPO3
==========================

In TYPO3, the extension passes its resource loader to the finisher:

- ``file``, ``url``, ``schema.file`` and ``schema.url`` follow the rules of the
  extension, see :ref:`Files <persistence-files>`: an ``EXT:`` path, a path
  relative to the public directory or an absolute path in the allowed
  directories, or a URL from the allowed hosts. ``file`` must have the type
  ``xml``, schema files the type ``xsd``.
- Schemas named in ``xs:include``, ``xs:import``, ``xs:redefine`` or
  ``xs:override`` are loaded with the same rules, relative to the schema that
  names them; they must be ``xsd`` files. Use relative locations in schemas
  named by an ``EXT:`` path or a path relative to the public directory.
- With the feature ``security.system.enforceAllowedFileExtensions``, ``xsd``
  must be an allowed file extension of TYPO3 (e.g. in
  ``$GLOBALS['TYPO3_CONF_VARS']['SYS']['miscfile_ext']``).
- A schema outside of the allowed directories and hosts is treated like a schema
  that cannot be loaded: ``MissingResourceException`` (1795200901), which stops
  the task.

The messages have these titles and texts, e.g. in the result of a task in the backend
module:

..  list-table::
    :header-rows: 1

    *   - ID
        - Title
        - Message

    *   - 1508776068
        - Validation failed
        - XML is invalid. There were [count] errors.

    *   - 1508914030
        - Validation succeeded
        - XML is valid.

    *   - 1508914547
        - Empty resource
        - Could not load resource or resource empty

Deprecated: Component\\Finisher\\ValidateXML
============================================

``CPSIT\T3importExport\Component\Finisher\ValidateXML`` takes the same ``file``,
``url`` and ``schema.file`` options; ``schema.url`` is not used. It loads the
whole document into memory and validates it against the DTD of the document
(libxml option ``LIBXML_DTDVALID``): without a schema, a document without
``DOCTYPE`` is reported as invalid. It logs error 1508774170 if
``target.schema`` is not a string. The differences are listed in
:ref:`Deprecations <deprecations-xml-components>`.
