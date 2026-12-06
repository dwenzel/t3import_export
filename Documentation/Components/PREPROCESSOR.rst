..  _components-preprocessor:

============
PreProcessor
============

PreProcessors are performed for *each record* of a task *after* Initializers and
before Converters, PostProcessors and Finishers. They receive their
configuration and an array containing the **current** record. PreProcessors
prepare the incoming record array for either the following components.
PreProcessors are optional. You may configure as many as you need.

Available PreProcessors:

- :ref:`EvaluateExpressionsPreProcessor <components-preprocessors-evaluate-expressions>`
  (core)
- :ref:`LookUpDB <components-preprocessors-look-up-db>` (deprecated since 4.5,
  use ``LookupPreProcessor``)
- ``LookupPreProcessor`` (core, ``processor.lookup@1``): copies columns of one
  row, or a list of rows, of a table into the record, see
  `LookupPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/LookupPreProcessor.html>`__
  in the configuration reference of the core and
  :ref:`LookUpDB and the core lookup <components-preprocessors-look-up-db-core-lookup>`
- :ref:`GenerateFileResource <components-preprocessors-generate-file>`: reads
  the file paths or URLs in ``sourceField``, copies each file into the directory
  ``targetDirectoryPath`` of the storage ``storageId`` (a file with the same
  name that is already there is used instead) and sets ``targetField`` to the
  file object, or with ``multipleRows`` to a list of file objects
- :ref:`GenerateUploadFile <components-preprocessors-generate-file>`: copies the
  files like ``GenerateFileResource`` and sets ``targetField`` to the path of
  the copied file (base path of the storage, ``targetDirectoryPath`` and file
  name), or ``''`` if it could not be copied
- ``TargetIdPreProcessor``, ``ResolveReferencePreProcessor`` (core): see
  :ref:`ID map and state components <persistence-idmap>`
- ``RelationListPreProcessor`` (core): see
  :ref:`Persistence <persistence-database-components-of-the-core>` and
  `RelationListPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/RelationListPreProcessor.html>`__
  in the configuration reference of the core
- :ref:`ValidateXMLPreProcessor <components-preprocessors-validate-xml>` (core;
  replaces the deprecated ``ValidateXML``)
- :ref:`XMLMapperPreProcessor <components-preprocessors-xml-mapper>` (core;
  replaces the deprecated ``XMLMapper``)

The pre-processors ``AddArrays``, ``Clean``, ``ConcatenateFields``,
``ImplodeArray``, ``MapFields``, ``MapFieldValues``, ``RemoveFields``,
``SetFieldValue``, ``StringToTime`` and ``UnsetEmptyFields`` were removed in
4.0. Use the pre-processors of ``cpsit/import-export-core`` (namespace
``CPSIT\ImportExportCore\Processor\``) instead, see
:ref:`Deprecations <deprecations-deprecated-in-32>` and the
`pre-processors <https://cps-it.github.io/import-export-core/Configuration/Components/index.html#pre-processors>`__
in the configuration reference of the core. Lists in their
configuration (e.g. ``rules`` of ``ValueRulesPreProcessor``) must be lists.

You may add your own PreProcessors. They **must** implement the
PreProcessorInterface and **may** inherit from AbstractPreProcessor.

PreProcessors are configured as a list below ``preProcessors`` of a task
(``import.tasks.<task identifier>.preProcessors`` or
``export.tasks.<task identifier>.preProcessors``):

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          preProcessors:
            - class: "Vendor\\Extension\\Component\\MyComponent"
              config:
                # configuration of the component

..  toctree::
    :hidden:
    :titlesonly:
    :glob:

    PreProcessors/*
