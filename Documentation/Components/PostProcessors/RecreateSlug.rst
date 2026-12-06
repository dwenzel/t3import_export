..  _components-postprocessors-recreateslug:

==========================
PostProcessor RecreateSlug
==========================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``post-processor.recreate-slug@1``
        - ``CPSIT\T3importExport\Component\PostProcessor\RecreateSlug``

Generates and updates slugs.

Configuration Example
---------------------

..  code-block:: yaml

    import:
      tasks:
        example:
          postProcessors:
            - component: post-processor.recreate-slug@1
              config:
                tableName: foo_table  # default: pages
                slugField: bar        # default: slug
                siteId: 2             # default: 1

Recreates the slug for table ``tableName`` for field ``slug`` with ``siteId``.

Options
-------

..  list-table::
    :header-rows: 1

    *   - option
        - type
        - required
        - default
        - description

    *   - config.tableName
        - string
        - no
        - ``pages``
        - table name

    *   - config.slugField
        - string
        - no
        - ``slug``
        - target field name for slug

    *   - config.siteId
        - int
        - no
        - ``1``
        - site id

Example records
---------------

**Source**

..  code-block:: php

    $record = [
       'slug' => 'foo-bar',
    ]

**Result**

..  code-block:: php

    $record = [
       'slug' => '/path/to/page/foo-bar'
    ]
