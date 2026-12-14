..  _components-initializers-deletefromtable:

===============
DeleteFromTable
===============

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``initializer.delete-from-table@1``
        - ``CPSIT\T3importExport\Component\Initializer\DeleteFromTable``

Deletes record from a database table. Use this initializer if you have to delete
records determined by *where* clause from table.

..  note::

    Options with SQL text need ``allowRawSql``, see
    :ref:`SQL in task configuration <persistence-raw-sql>`.

Configuration
=============

Required
--------

- **component** (or **class**) *string*

  identifier ``initializer.delete-from-table@1`` or class name
  *CPSIT\\T3importExport\\Component\\Initializer\\DeleteFromTable*

- **config.table** *string*

  name of the table from which records should be deleted

- **config.where** *string*

  where clause for *delete* query.

Optional
--------

- **config.disable** *boolean*

  If the value is 1, the initializer will not be called. See
  :ref:`Components <component-disable-components>` for ``if.result.hasMessage``
  and ``expression``.

Database connection
-------------------

The initializer uses the connection that the table is mapped to in
``$GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']`` (``Default`` without
mapping). An option ``identifier`` is ignored.

The ``where`` clause is SQL and used as it is; the configuration must come from
trusted sources.

Example
-------

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          initializers:
            - component: initializer.delete-from-table@1
              config:
                # initializer is disabled if the expression is true
                disable:
                  expression: "false"  # your condition
                table: sys_category
                where: 'title LIKE "%foo%"'
