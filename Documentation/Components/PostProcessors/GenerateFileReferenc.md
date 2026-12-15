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

### Options
| option                    | type    | required |description         |
| --------------------------| ------- | ---------|------------------- |
| config.sourceField        | string  | yes      | source field name  |
| config.targetField        | string  | yes      | target field name  |
| config.targetPage         | integer | no       | ID of the page in which the file reference should be stored. |
| config.ignoreIdentity     | bool    | no       | If 1, the uid of the record which gets the reference (`uid_foreign`) is not taken from the identity field (`config.identityField`, default `__identity`) of the record. For objects, the reference is created without this uid; for arrays, no reference record is created. Default: 0 |
| config.allowedStorages    | string, integer or array | no | Comma separated list (or an array) of storage uids, positive integers. An empty or invalid value makes the configuration invalid (error 1795400601). If set, only files of these storages are referenced; for other files no reference is created, an existing reference is kept and a notice is logged (message ID 1795400602). |

The file uid is taken from the record. **Recommendation:** if the records
come from data which is not fully trusted, set `config.allowedStorages` to
the storages of the imported files. Otherwise the data can reference any
file of any storage. For arrays, the reference record gets the uid of the
record from its identity field, so the data can choose which record of
`config.tableName` gets the reference; set `config.ignoreIdentity = 1` if
this is not wanted. Arrays without this uid get no reference record.
