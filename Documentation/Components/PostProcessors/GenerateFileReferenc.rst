..  _components-postprocessors-generatefilereferenc:

===================================
PostProcessor GenerateFileReference
===================================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``post-processor.file-reference@1``
        - ``CPSIT\T3importExport\Component\PostProcessor\GenerateFileReference``

Generates and updates file references.

Example
-------

..  code-block:: yaml

    import:
      tasks:
        example:
          postProcessors:
            - component: post-processor.file-reference@1
              config:
                sourceField: image
                targetField: importedImage
                targetPage: 52

Generates a file reference in ``targetField`` for the file id found in
``sourceField``. The file reference record is created in ``targetPage``. The
file must exist (i.e., a record with this uid in sys_file). Existing references
in ``targetField`` are updated.

Records converted to arrays (for example for ``DataTargetDB``) get a record in
``sys_file_reference`` instead. It uses ``tableName``, ``fieldName``, ``crop``
and ``targetPage``; the uid of the record is read from ``identityField``.
Records without this field are skipped. No record is created if a reference with
the same file, uid, ``tableName`` and ``fieldName`` exists already. The target
field is set to ``1``.

The file UID and the uid of the record (``identityField``, default
``__identity``) come from the records. If the records come from external data,
restrict the storages with ``allowedStorages``, so that only files of these
storages can be referenced. With ``ignoreIdentity: true``, the uid of the record
is not taken from the record:

..  code-block:: yaml

    postProcessors:
      - component: post-processor.file-reference@1
        config:
          sourceField: imageId
          targetField: image
          allowedStorages: [1]

..  code-block:: yaml

    postProcessors:
      - component: post-processor.file-reference@1
        config:
          sourceField: imageId
          targetField: image
          identityField: uid
          tableName: tt_content
          fieldName: image
          targetPage: 52

Options
-------

..  list-table::
    :header-rows: 1

    *   - option
        - type
        - required
        - description

    *   - config.sourceField
        - string
        - yes
        - source field name (uid of the file in ``sys_file``)

    *   - config.targetField
        - string
        - yes
        - target field name

    *   - config.targetPage
        - integer
        - no
        - ID of the page in which the file reference should be stored

    *   - config.identityField
        - string
        - no
        - field with the uid of the record, default ``__identity``

    *   - config.tableName
        - string
        - no
        - table of the record (``tablenames`` of the reference), default empty

    *   - config.fieldName
        - string
        - no
        - field of the record (``fieldname`` of the reference), default empty

    *   - config.crop
        - string
        - no
        - crop configuration of the reference (array records only), default empty

    *   - config.allowedStorages
        - list or string
        - no
        - UIDs of the storages whose files may be referenced (positive
          integers), as list, single UID or comma-separated string, e.g.
          ``[1]``. For a file of another storage no reference is created and an
          existing reference is kept (notice 1797200502). Default: all storages

    *   - config.ignoreIdentity
        - boolean
        - no
        - do not take the uid of the record from ``identityField``: a domain
          object gets a reference without uid of the record, a record converted
          to an array gets no reference row. Default: false
