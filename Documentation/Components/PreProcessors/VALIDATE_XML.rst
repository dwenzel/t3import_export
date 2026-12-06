..  _components-preprocessors-validate-xml:

=======================
ValidateXMLPreProcessor
=======================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``processor.validate-xml@1``
        - ``CPSIT\ImportExportCore\Processor\ValidateXMLPreProcessor``

Checks that fields of a record hold well-formed XML and, with ``schema``, that
the XML is valid against an XML schema (XSD). At the first invalid field, the
record gets the field ``xmlValidationFailed`` with the value ``true``.

The options, the result, the messages and the exceptions are described in the
configuration reference of the core:
`ValidateXMLPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/ValidateXMLPreProcessor.html>`__.

Use ``CPSIT\ImportExportCore\Processor\ValidateXMLPreProcessor`` of
``cpsit/import-export-core``. The pre-processor of the extension,
``CPSIT\T3importExport\Component\PreProcessor\ValidateXML``, is deprecated since
4.0 and will be removed in 5.0, see
:ref:`Deprecations <deprecations-xml-components>`.

Example
=======

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.validate-xml@1
        config:
          fields: "body,teaser"
          identifier: "id"
          schema:
            file: "EXT:my_extension/Resources/Private/Schema/body.xsd"

Schemas in TYPO3
================

In TYPO3, the extension passes its resource loader to the pre-processor:

- ``schema.file`` and ``schema.url`` follow the rules of the extension, see
  :ref:`Files <persistence-files>`: an ``EXT:`` path, a path relative to the
  public directory or an absolute path in the allowed directories, or a URL from
  the allowed hosts.
- Schemas named in ``xs:include``, ``xs:import``, ``xs:redefine`` or
  ``xs:override`` are loaded with the same rules, relative to the schema that
  names them; they must be ``xsd`` files. Use relative locations in schemas
  named by an ``EXT:`` path or a path relative to the public directory.
- With the feature ``security.system.enforceAllowedFileExtensions``, ``xsd``
  must be an allowed file extension of TYPO3 (e.g. in
  ``$GLOBALS['TYPO3_CONF_VARS']['SYS']['miscfile_ext']``).
- A schema outside of the allowed directories and hosts is treated like a schema
  that cannot be loaded: ``MissingResourceException`` (1646301113), which stops
  the task.

Each error of the XML parser or the schema validation is logged with this
title and message, e.g. in the result of a task in the backend module; the field,
the record ID and the error are in the additional information:

..  list-table::
    :header-rows: 1

    *   - ID
        - Title
        - Message

    *   - 1646304431
        - Validation Error
        - XML is invalid
