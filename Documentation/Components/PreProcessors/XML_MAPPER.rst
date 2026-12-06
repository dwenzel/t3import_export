..  _components-preprocessors-xml-mapper:

=====================
XMLMapperPreProcessor
=====================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``processor.xml-mapper@1``
        - ``CPSIT\ImportExportCore\Processor\XMLMapperPreProcessor``

Marks fields of a record for writing as XML with ``DataTargetXMLStream``: as
attribute, as text or CDATA section of the parent element, under another element
name, or as separate row.

The rules in ``fields`` and their effect are described in the configuration
reference of the core:
`XMLMapperPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/XMLMapperPreProcessor.html>`__.
The core has no XML target. In this extension, the converter
``ArrayToXMLStream`` (``converter.xml-stream@1``) reads the markers
(``@attribute``, ``@value``, ``@cdata``, ``@mapTo``, ``@separateRow``) and
converts the record for ``DataTargetXMLStream``. It does not run automatically:
configure it under ``converters`` of the task.

Use ``CPSIT\ImportExportCore\Processor\XMLMapperPreProcessor`` of
``cpsit/import-export-core``. The pre-processor of the extension,
``CPSIT\T3importExport\Component\PreProcessor\XMLMapper``, is deprecated since
4.0 and will be removed in 5.0, see
:ref:`Deprecations <deprecations-xml-components>`.

Example
=======

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.xml-mapper@1
        config:
          fields:
            id: "@attribute"
            teaser: "@cdata"
            author:
              mapTo: "creator"
            categories:
              children:
                uid: "@attribute"

The record ``{id: 1, teaser: 'Text', author: 'Jane', categories: [{uid: 4}]}``
becomes:

..  code-block:: yaml

    teaser: {'@value': 'Text', '@cdata': true}
    author: {'@value': 'Jane', '@mapTo': 'creator'}
    categories: [{'@attribute': {uid: 4}}]
    '@attribute': {id: 1}
