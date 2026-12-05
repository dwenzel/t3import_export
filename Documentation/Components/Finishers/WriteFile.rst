..  _components-finishers-writefile:

==================
Finisher WriteFile
==================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``finisher.write-file@1``
        - ``CPSIT\T3importExport\Component\Finisher\WriteFile``

Writes a result to a file. The result is assumed to be a file. Its location must
be found in the info of the current task result.

Examples
--------

**Minimal Configuration**

..  code-block:: yaml

    import:
      tasks:
        example:
          # [...]
          finishers:
            - component: finisher.write-file@1
              config:
                target:
                  name: bar.xml

Write the file from ``result.info`` into the file ``bar.xml`` in the root
directory of the storage with ID 1. It is assumed that the *info* property of
the result contains a ``FileInfo`` object. This object must describe the source
file object.

**Extended Configuration**

..  code-block:: yaml

    import:
      tasks:
        example:
          # [...]
          finishers:
            - component: finisher.write-file@1
              config:
                target:
                  name: bar.xml
                  storage: 7
                  conflictMode: replace
                  directory: foo/baz

Write the file from ``result.info`` into the file ``bar.xml`` in the directory
``foo/baz`` of the storage with ID 7.

Options
-------

..  list-table::
    :header-rows: 1

    *   - option
        - type
        - required
        - default
        - description

    *   - config.target.name
        - string
        - yes
        -
        - target file name. Must be allowed for written files, see
          :ref:`Names of written files <persistence-files-names-of-written-files>`
          (exception code 1795400103 or 1795300103)

    *   - config.target.storage
        - integer
        - no
        - 1
        - ID of the storage in which the file should be written. If not set default
          storage is used.

    *   - config.target.directory
        - string
        - no
        -
        - target directory name. If the directory does not exist, it will be
          created in the selected storage

    *   - config.target.conflictMode
        - string
        - no
        - changeName
        - which strategy to use when a file already exists. Allowed: cancel,
          replace, changeName
