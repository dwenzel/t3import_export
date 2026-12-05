..  _components-initializers-truncatetables:

==============
TruncateTables
==============

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``initializer.truncate-tables@1``
        - ``CPSIT\T3importExport\Component\Initializer\TruncateTables``

Truncates (empties) database tables.

Configuration
=============

required
--------

- **component** (or **class**) identifier ``initializer.truncate-tables@1`` or
  class name *CPSIT\\T3importExport\\Component\\Initializer\\TruncateTables*
- **config.tables** comma separated list of table names All tables will be
  truncated.

optional
--------

- **config.disable** *boolean*

  If the value is 1, the initializer will not be called. See
  :ref:`Components <component-disable-components>` for ``if.result.hasMessage``
  and ``expression``.

Database connection
-------------------

The initializer uses the connection that each table is mapped to in
``$GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']`` (``Default`` without
mapping). An option ``identifier`` is ignored.

Example
-------

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          initializers:
            - component: initializer.truncate-tables@1
              config:
                # initializer is disabled if the expression is true
                disable:
                  expression: "false"  # your condition
                # all tables will be truncated!
                tables: >-
                  tx_t3events_domain_model_event,tx_t3events_domain_model_performance,
                  tx_t3events_event_person_mm,tx_t3events_event_genre_mm,tx_t3events_event_audience_mm,
                  tx_t3events_event_department_mm,tx_t3events_event_tag_mm,tx_t3events_event_venue_mm
