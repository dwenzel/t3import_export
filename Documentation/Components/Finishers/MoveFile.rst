..  _components-finishers-movefile:

=================
Finisher MoveFile
=================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``finisher.move-file@1``
        - ``CPSIT\T3importExport\Component\Finisher\MoveFile``

Moves an existing file.

Examples
--------

**Minimal Configuration**

..  code-block:: yaml

    import:
      tasks:
        example:
          finishers:
            - component: finisher.move-file@1
              config:
                source:
                  name: foo.xml
                target:
                  name: bar.xml

Renames the file ``foo.xml`` into ``bar.xml``. It is assumed that the source
file exists in the root directory of the storage with ID 1 (default storage).
The file must be readable and the directory writable for the current user. Note:
The rights for scripts run by scheduler task or at the command line might
differ.

**Extended Configuration**

..  code-block:: yaml

    import:
      tasks:
        example:
          finishers:
            - component: finisher.move-file@1
              config:
                source:
                  name: foo.xml
                  storage: 2
                  directory: foo/bar
                target:
                  name: bar.xml
                  storage: 7
                  conflictMode: overrideExistingFile
                  directory: boom

Renames (moves) the file ``foo.xml`` from directory ``foo/bar`` of the storage
with ID ``2`` to the file ``bar.xml`` in the directory ``boom`` of the storage
with ID ``7``.

Options
-------

..  list-table::
    :header-rows: 1

    *   - option
        - type
        - required
        - default
        - description

    *   - config.source.name
        - string
        - yes
        -
        - source file name

    *   - config.source.storage
        - integer
        - no
        - 1
        - ID of the storage in which the file should be written. If not set default
          storage is used.

    *   - config.source.directory
        - string
        - no
        -
        - target directory name. If the directory does not exist, it will be
          created in the selected storage

    *   - config.target.name
        - string
        - yes
        -
        - target file name. Must be allowed for written files (without
          ``target.name``, the source name is checked), see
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
        - renameNewFile
        - which strategy to use when a file already exists. Allowed: cancel,
          renameNewFile, overrideExistingFile

Messages
--------

**Notices**

..  list-table::
    :header-rows: 1

    *   - ID
        - title
        - message

    *   - 1509024162
        - File moved
        - File [source file name] has been moved succesfully to [target file name].

**Errors**

..  list-table::
    :header-rows: 1

    *   - ID
        - title
        - message

    *   - 1509011717
        - Empty configuration
        - Configuration must not be empty

    *   - 1509011925
        - Missing target
        - config.target.name. must be a string

    *   - 1509022342
        - Missing source
        - config.source.name. must be a string
