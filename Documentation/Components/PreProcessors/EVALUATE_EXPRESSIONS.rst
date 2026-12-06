..  _components-preprocessors-evaluate-expressions:

===============================
EvaluateExpressionsPreProcessor
===============================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``processor.evaluate-expressions@1``
        - ``CPSIT\ImportExportCore\Processor\EvaluateExpressionsPreProcessor``

Sets fields of the record from expressions of the
`Symfony ExpressionLanguage <https://symfony.com/doc/current/reference/formats/expression_language.html>`__.
The pre-processor is part of ``cpsit/import-export-core``; it replaces
``EvaluateExpressions`` of this extension since version 4.0.

The options, the functions available in the expressions (``upper``, ``lower``,
``trim``, ``date``, ``strtotime``) and the errors are described in the
configuration reference of the core:
`EvaluateExpressionsPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/EvaluateExpressionsPreProcessor.html>`__.

The extension registers the ``ExpressionEvaluator`` of the core; no other
functions are added. The same functions are available in the values of
:ref:`DataSourceDB <persistence-datasourcedb>` given as ``expression``.

Example
=======

..  code-block:: yaml

    preProcessors:
      10:
        component: processor.evaluate-expressions@1
        config:
          fields:
            teaser: "record['teaser'] ?: record['abstract']"
            title: "upper(trim(record['title']))"
            bodytext: "'<p>' ~ record['bodytext'] ~ '</p>'"
            starttime: "strtotime(record['date'])"
            hidden: "(record['status'] ?? '') == 'archived' ? 1 : 0"

Migration from RenderContent
============================

The pre-processor RenderContent rendered TypoScript content objects. It was
removed in version 4.0
(`#75 <https://github.com/dwenzel/t3import_export/issues/75>`__).

..  list-table::
    :header-rows: 1

    *   - TypoScript (``TEXT``)
        - Expression

    *   - ``field = teaser // abstract``
        - ``record['teaser'] ?: record['abstract']``

    *   - ``value = foo``
        - ``'foo'``

    *   - ``field = title`` + ``case = upper``
        - ``upper(record['title'])``

    *   - ``field = title`` + ``trim = 1``
        - ``trim(record['title'])``

    *   - ``field = bodytext`` + ``wrap = <p>|</p>``
        - ``'<p>' ~ record['bodytext'] ~ '</p>'``

    *   - ``field = tstamp`` + ``date = Y-m-d``
        - ``date('Y-m-d', record['tstamp'])``

    *   - ``COA`` with ``10``, ``20``
        - concatenation with ``~``

    *   - ``if.isTrue.field = x``
        - ``record['x'] ? ... : ...``

Data that needs a frontend page (``getData`` with ``TSFE:`` or ``page:``,
references like ``< lib.foo``) has no equivalent.
