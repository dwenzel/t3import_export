..  _components-postprocessors-setl10nparent:

===========================
PostProcessor SetL10nParent
===========================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``post-processor.l10n-parent@1``
        - ``CPSIT\T3importExport\Component\PostProcessor\SetL10nParent``

Sets the localization parent of a converted record (an array, e.g. for
``DataTargetDB``).

Configuration Example
---------------------

..  code-block:: yaml

    import:
      tasks:
        example:
          postProcessors:
            - component: post-processor.l10n-parent@1
              config:
                subject:
                  parentField: l10n_parent
                parent:
                  table: tx_foo_bar
                  identityField: uid
                  matchField: import_id
                  prefix: RECORD_DE-

Reads the value of ``subject.parentField`` of the converted record, puts
``parent.prefix`` in front of it and looks for a row in ``parent.table`` whose
``parent.matchField`` has this value. If a row is found, the localization parent
field of the converted record is set to the value of ``parent.identityField`` of
that row (and the translation source field with ``setL10nSource``). If the value
is empty or no row is found, the record is not changed.

The query uses the connection that ``parent.table`` is mapped to.

..  _components-postprocessors-setl10nparent-fields:

Target fields
-------------

The names of the fields that are set are read from ``ctrl`` in the TCA of
``parent.table`` (records and their translations are stored in the same
table):

..  list-table::
    :header-rows: 1

    *   - field
        - TCA ``ctrl`` key
        - fallback

    *   - localization parent
        - ``transOrigPointerField``
        - ``l10n_parent``

    *   - translation source (only with ``setL10nSource``)
        - ``translationSource``
        - ``l10n_source``

If the TCA does not define a key, the fallback is used. For tables like
``pages`` this gives ``l10n_parent`` and ``l10n_source``, for ``tt_content``
``l18n_parent`` and ``l10n_source``. The field that is set does not depend on
``subject.parentField``.

..  _components-postprocessors-setl10nparent-restrictions:

Query restrictions
------------------

The parent is looked up with the default query restrictions of TYPO3. They
depend on the TCA of ``parent.table`` (``ctrl.delete`` and
``ctrl.enablecolumns``). A parent is not found if it is

*   deleted,
*   hidden (disabled),
*   not yet visible (start time in the future) or
*   no longer visible (end time in the past).

In these cases the record is not changed. A table without ``ctrl.delete`` and
``ctrl.enablecolumns`` (e.g. a table without TCA) is looked up without these
restrictions. The restrictions can not be configured.

The pre-processor ``processor.lookup@1`` of the core (since core 0.9) does not
replace ``SetL10nParent`` yet: it compares the raw value of a field (no
``prefix``), supports only equality conditions (no start and end time), does
not read the TCA for the field names and writes the columns to fields named
prefix + column name, see
:ref:`LookUpDB and the core lookup <components-preprocessors-look-up-db-core-lookup>`
(`#235 <https://github.com/dwenzel/t3import_export/issues/235>`__).

For domain objects (after ``ArrayToDomainObject``) use
:ref:`TranslateObject <components-postprocessors-translateobject>`.

Options
-------

..  list-table::
    :header-rows: 1

    *   - option
        - type
        - required
        - description

    *   - config.subject.parentField
        - string
        - yes
        - field of the converted record with the value to match

    *   - config.parent.table
        - string
        - yes
        - table of the localization parent

    *   - config.parent.matchField
        - string
        - yes
        - field of the parent table that is compared with the value

    *   - config.parent.identityField
        - string
        - yes
        - field of the parent row that is written to the localization parent
          field, e.g. ``uid``.
          Without it the configuration is invalid.

    *   - config.parent.prefix
        - string
        - no
        - prefix put in front of the value before matching. Must not be empty.

    *   - config.setL10nSource
        - bool
        - no
        - also set the translation source field (see
          :ref:`Target fields <components-postprocessors-setl10nparent-fields>`)

Example records
---------------

**Converted record**

..  code-block:: php

    $record = [
       'sys_language_uid' => 1,
       'import_id' => 'RECORD_EN-5',
       'l10n_parent' => 4,
    ];

**Parent row** in ``tx_foo_bar``

..  code-block:: php

    $parent = [
      'uid' => 17,
      'import_id' => 'RECORD_DE-4',
      'sys_language_uid' => 0,
    ];

**Result**

..  code-block:: php

    $record = [
       'sys_language_uid' => 1,
       'import_id' => 'RECORD_EN-5',
       'l10n_parent' => 17,
    ];
