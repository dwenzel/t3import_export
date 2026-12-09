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
                  allowedStorages = 1
              }
          }
      }
}
```
Generates a file reference in `targetField` for the file id found in `sourceField`. The file reference record is created in `targetPage`.
The file must exist  (i.e. a record with this uid in sys_file).
Existing references in `targetField` are updated.

The file id usually comes from the imported data. Without the option
`allowedStorages`, a reference to any file of any storage can be created.
We recommend `allowedStorages` with the storages of the imported files:
files of other storages are not referenced, the existing reference is kept and
a notice (code 1795600302) is added to the result. A file which does not exist
is not referenced, without a message, as without this option.

The file reference is created for the record which is imported (its relation
is set when the record is persisted); the uid of the related record is not
taken from the imported data on this version.

### Options
| option                    | type    | required |description         |
| --------------------------| ------- | ---------|------------------- |
| config.sourceField        | string  | yes      | source field name  |
| config.targetField        | string  | yes      | target field name  |
| config.targetPage         | integer | no       | ID of the page in which the file reference should be stored. |
| config.allowedStorages    | string or array | no | comma separated list (or array) of storage uids (positive integers). Only files of these storages are referenced. Default: files of all storages |
