..  _components-finishers-clearcache:

===================
Finisher ClearCache
===================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``finisher.clear-cache@1``
        - ``CPSIT\T3importExport\Component\Finisher\ClearCache``

Clears caches. Currently only *all*, and *pages* cache are supported. Arbitrary
caches or cache groups are not supported yet. **Note**: Nothing will be done, if
the result is empty. Tasks in a set share one result, so the finisher also acts
on the records of earlier tasks of the set, and ``classes`` checks the first
item of the first task with records.

Examples
--------

**all**

..  code-block:: yaml

    import:
      tasks:
        example:
          # [...]
          finishers:
            - component: finisher.clear-cache@1
              config:
                all: 1

Clear all caches (if result not empty).

**pages**

..  code-block:: yaml

    import:
      tasks:
        example:
          # [...]
          finishers:
            - component: finisher.clear-cache@1
              config:
                pages: '1,3,5'

Clear pages 1,3 and 5 (if result not empty).

**Classes**

..  code-block:: yaml

    import:
      tasks:
        example:
          # [...]
          finishers:
            - component: finisher.clear-cache@1
              config:
                classes:
                  NameSpaced\ClassName\OfResult:
                    pages: '4'

Clear cache for page 4 (The first entry in result must be an object of the given
class)

Options
-------

..  list-table::
    :header-rows: 1

    *   - option
        - type
        - required
        - description

    *   - config.all
        - string
        - no
        - when set to *any* value, all caches will be cleared

    *   - config.pages
        - string
        - no
        - Comma separated list of page ids. Clears the selected pages.

    *   - config.classes
        - array
        - no
        - The key of each entry in the array must be a class name, the value an
          array with page identifieres
