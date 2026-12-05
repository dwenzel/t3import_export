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

Sets fields of the record from expressions. The pre-processor is part of
``cpsit/import-export-core``; it replaces ``EvaluateExpressions`` of this
extension since version 4.0. The expressions are evaluated with the
`Symfony ExpressionLanguage <https://symfony.com/doc/current/reference/formats/expression_language.html>`__.

The fields are evaluated in the configured order. Each expression gets the
variable ``record`` with the current record, including fields set by earlier
expressions of the same pre-processor.

Configuration
=============

Required
--------

- **component** (or **class**) *string* identifier
  ``processor.evaluate-expressions@1`` or class name
  *CPSIT\\ImportExportCore\\Processor\\EvaluateExpressionsPreProcessor*

- **config.fields** *array* field name => expression. The result of the
  expression is written to the field.

An invalid expression throws an ``InvalidConfigurationException``.

Functions
---------

Besides the
`built-in syntax <https://symfony.com/doc/current/reference/formats/expression_language.html>`__
(``~`` concatenates strings, ``?:``, ``??``, ``? :``, ``in``, ``matches``), the
following functions are available:

..  list-table::
    :header-rows: 1

    *   - Function
        - PHP function

    *   - ``upper(string)``
        - ``mb_strtoupper()``

    *   - ``lower(string)``
        - ``mb_strtolower()``

    *   - ``trim(string)``
        - ``trim()``

    *   - ``date(format, timestamp)``
        - ``date()``

    *   - ``strtotime(string)``
        - ``strtotime()``

Example
-------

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
