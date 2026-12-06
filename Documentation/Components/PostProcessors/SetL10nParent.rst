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

``SetL10nParent`` is deprecated since 4.5 and will be removed in 5.0
(`#235 <https://github.com/dwenzel/t3import_export/issues/235>`__). Use the
pre-processor ``processor.lookup@1`` of the core, see
:ref:`Migration to the core lookup <components-postprocessors-setl10nparent-migration>`.
It writes a message to the deprecation log and works as before.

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

..  _components-postprocessors-setl10nparent-migration:

Migration to the core lookup
----------------------------

The core pre-processor ``processor.lookup@1``
(``CPSIT\ImportExportCore\Dbal\LookupPreProcessor``, extended in
``cpsit/import-export-core`` 0.11) replaces ``SetL10nParent``, see
`LookupPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/LookupPreProcessor.html>`__
in the configuration reference of the core and the
:ref:`migration of LookUpDB <components-preprocessors-look-up-db-core-lookup>`.

..  list-table::
    :header-rows: 1

    *   - ``SetL10nParent``
        - ``processor.lookup@1``

    *   - ``parent.table``
        - ``table``; set ``connection`` if the table is mapped to another
          connection than ``Default``

    *   - ``parent.matchField``, ``subject.parentField`` and ``parent.prefix``
        - ``match: {<matchField>: {field: <parentField>, prefix: <prefix>}}``

    *   - ``parent.identityField``, written to the field from
          ``ctrl.transOrigPointerField``
        - ``columns: [{column: <identityField>, field: l10n_parent}]``

    *   - ``setL10nSource``, written to the field from ``ctrl.translationSource``
        - a second item ``{column: <identityField>, field: l10n_source}``

    *   - default query restrictions of TYPO3
        - ``values`` (``deleted``, ``hidden``) and ``filter`` (start and end
          time with ``{date: P0D}``)

    *   - parent not found: the record is not changed
        - ``onMissing: keep`` (default); ``remove`` removes the fields of
          ``columns``, ``fail`` lets the task fail

Before (the example above with ``setL10nSource``):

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
                setL10nSource: 1

After:

..  code-block:: yaml

    import:
      tasks:
        example:
          preProcessors:
            - component: processor.lookup@1
              config:
                table: tx_foo_bar
                connection: Default
                match:
                  import_id:
                    field: l10n_parent
                    prefix: RECORD_DE-
                values:
                  deleted: 0
                  hidden: 0
                filter:
                  all:
                    - { field: starttime, op: '<=', value: { date: P0D } }
                    - any:
                        - { field: endtime, op: '=', value: 0 }
                        - { field: endtime, op: '>', value: { date: P0D } }
                columns:
                  - { column: uid, field: l10n_parent }
                  - { column: uid, field: l10n_source }

The value of ``l10n_parent`` (``4``) is matched as ``RECORD_DE-4`` and replaced
by the ``uid`` of the parent (``17``); ``l10n_source`` gets the same value. If
no visible parent is found, the record is not changed, as with
``SetL10nParent``. Add ``onMissing: remove`` to remove ``l10n_parent`` and
``l10n_source`` instead, so that the unresolved value is not written, or
``onMissing: fail`` to let the task fail.

Notes:

*   Write the conditions for the columns that the TCA of the table defines in
    ``ctrl.delete`` and ``ctrl.enablecolumns``, and leave out those it does not
    define. The core lookup does not read the TCA. ``fe_group`` is not checked
    by ``SetL10nParent`` either.
*   The core lookup does not read the field names from the TCA: write the
    fields of ``ctrl.transOrigPointerField`` and ``ctrl.translationSource``
    in ``columns``, e.g. ``l18n_parent`` for ``tt_content``.
*   A condition such as ``sys_language_uid: 0`` in ``values`` makes sure that
    only a record of the default language is used as parent.
    ``SetL10nParent`` does not check the language.
*   ``processor.lookup@1`` is a pre-processor: it runs before the converters
    on the record of the source, ``SetL10nParent`` runs after them on the
    converted record. Tasks that write arrays (e.g. with ``DataTargetDB``,
    without converter) get the same result. Configure the lookup as the last
    pre-processor, since later pre-processors can change its fields as well.
    If a converter changes the field with the match value, prepare the field
    with other pre-processors before the lookup.
*   The core lookup does not read the table mapping of TYPO3; without
    ``connection`` it uses ``Default``.
*   If the field with the match value is missing, ``null`` or ``''``, neither
    runs a query. ``SetL10nParent`` also runs no query for ``0`` and ``'0'``;
    the core lookup looks for the value ``0`` (or ``prefix`` + ``0``).
*   ``SetL10nParent`` uses the start and end time of the request (TYPO3's
    access time, rounded to the minute); the core lookup takes the current time
    for each record.
*   ``SetL10nParent`` passes an integer value as integer, also for a string
    column (on MySQL and MariaDB ``42`` then also matches ``'042'``). The core
    lookup passes it with the type of the column, as string for a string
    column, which is stricter.

..  warning::

    With an integer ``matchField`` (e.g. ``uid`` or ``pid``) and without
    ``prefix``, the value ``0`` makes the core lookup find every row whose
    column is ``0``, e.g. the root page for ``match: {pid: l10n_parent}``.
    ``SetL10nParent`` leaves the field unchanged for ``0``. Exclude the value
    with a condition in ``filter``, so that no row is found and ``onMissing``
    applies:

    ..  code-block:: yaml

        match:
          pid: l10n_parent
        filter:
          field: pid
          op: '<>'
          value: 0

    Combine it with other conditions in an ``all`` group. The example above
    matches a string column with a prefix and needs no such condition.

No equivalent in the core yet: field names from the TCA, restrictions from the
TCA, the connection from the table mapping and the role as post-processor.
Configurations that depend on them can keep using ``SetL10nParent`` until 5.0.
