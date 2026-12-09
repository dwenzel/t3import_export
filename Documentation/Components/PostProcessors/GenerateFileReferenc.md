PostProcessor GenerateFileReference
===================================

Generates and updates file references.

### Example

```typo3_typoscript
module.tx_t3importexport.settings.import.tasks.example {
  postProcessors {
    10 {
      class = CPSIT\T3importExport\Component\PostProcessor\GenerateFileReference
      config {
        sourceField = image
        targetField = importedImage
        targetPage = 52
      }
    }
  }
}
```

Generates a file reference in `targetField` for the file id found in
`sourceField`. The file reference record is created in `targetPage`.
The file must exist (i.e., a record with this uid in sys_file).
Existing references in `targetField` are updated.

### Options

| option             | type    | required | description                      |
|--------------------|---------|----------|----------------------------------|
| config.sourceField | string  | yes      | source field name                |
| config.targetField | string  | yes      | target field name                |
| config.targetPage  | integer | no       | ID of the page in which the file |
|                    |         |          | reference should be stored.      |
| config.identityField | string | no | Field of the converted record with the uid of the record which gets the reference (`uid_foreign`), default: `__identity` |
| config.allowedStorages | string, integer or array | no | Comma separated list (or array) of storage IDs (positive integers). A file reference is only created for a file in one of these storages; for other files, a notice (1795400341) is logged, no reference is created and an existing reference is kept. Default: all storages |
| config.ignoreIdentity | bool | no | Do not take the uid of the record which gets the reference from `identityField` of the record. For arrays, no reference record is created then; for objects, the reference is set on the object. The option `ignoreIdentity` of `DataTargetDB` does not change this component. Default: `false` |

### Recommended options

The file id in `sourceField` comes from the record. If the records come from
a source which is not under your control, restrict the storages of the
files:

```yaml
postProcessors:
  image:
    class: CPSIT\T3importExport\Component\PostProcessor\GenerateFileReference
    config:
      sourceField: image
      targetField: importedImage
      allowedStorages: '1'
      ignoreIdentity: true
```

An invalid value of `allowedStorages` (empty, a key without value, booleans, not a list of positive IDs)
makes the configuration invalid (error 1795400342), as does a value of
`ignoreIdentity` which is not scalar (error 1795400343). A file which does not
exist is skipped without message, as before.
