..  _components-initializers-insertmultiple:

==============
InsertMultiple
==============

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``initializer.insert-multiple@1``
        - ``CPSIT\T3importExport\Component\Initializer\InsertMultiple``

Inserts multiple rows into a database table. Use this initializer if you have to
insert a few records into a table.

Configuration
=============

required
--------

- **component** (or **class**) *string*

  identifier ``initializer.insert-multiple@1`` or class name
  *CPSIT\\T3importExport\\Component\\Initializer\\InsertMultiple*

- **config.table** *string*

  ..  code-block:: text

        name of the table into which records are inserted

- **config.fields** *string*

  comma separated list of fields to insert

- **config.rows** *array*

  Records to insert. Each entry **must** be a comma separated list of values.
  Their order **must** match *config.fields*. Values are split at every comma
  and trimmed, so a value can not contain a comma (see
  :ref:`Limitations <components-initializers-insertmultiple-limitations>`).

optional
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

Messages
--------

**Errors**

..  list-table::
    :header-rows: 1

    *   - ID
        - title
        - message

    *   - 1796461767
        - Insert failed
        - Rows could not be inserted into table [table]: [reason]

If the insert fails (e.g. a duplicate key or an unknown field), the error is
added to the task result, with the message of the database as reason. The task
continues. Later components can be disabled by this message with the option
``disable.if.result.hasMessage``, see
:ref:`Components <component-disable-components>`:

..  code-block:: yaml

              config:
                disable:
                  if:
                    result:
                      hasMessage: '1796461767'

..  _components-initializers-insertmultiple-limitations:

Limitations
-----------

Each entry of *config.rows* is split at every comma. A value that contains a
comma (e.g. a title or a list of uids) is split into two values, and the insert
fails or writes the wrong fields. There is no escaping.

Empty values are removed as well. The row ``15,,Urgent,0`` gives three values
for four fields, and the insert fails.

The parsing is kept as it is, so that existing configurations do not change.

The core ``cpsit/import-export-core`` (^0.8) has no initializer that takes the
rows as a list of maps (``field: value``) yet. Initializers for the core's DBAL
layer are planned in
`core#138 <https://github.com/CPS-IT/import-export-core/issues/138>`__.

Example
-------

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          initializers:
            - component: initializer.insert-multiple@1
              config:
                # initializer is disabled if the expression is true
                disable:
                  expression: "false"  # your condition
                table: sys_category
                fields: uid,pid,title,parent
                rows:
                  10: 15,10,Urgent,0
                  20: 16,10,Cool,15
                  30: 17,10,Nasty,15
