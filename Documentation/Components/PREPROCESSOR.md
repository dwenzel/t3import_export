PreProcessor
=============

PreProcessors are performed for *each record* of a task *after* Initializers and before Converters, PostProcessors and Finishers.
They receive their configuration and an array containing the **current** record.
PreProcessors prepare the incoming record array for either the following components.
PreProcessors are optional. You may configure as many as you need.

Available PreProcessors:
* [AddArrays](./PreProcessors/ADD_ARRAYS.md) (deprecated)
* [Clean](./PreProcessors/CLEAN.md) (deprecated)
* [ConcatenateFields](./PreProcessors/CONCATENATE_FIELDS.md) (deprecated)
* [EvaluateExpressions](./PreProcessors/EVALUATE_EXPRESSIONS.md)
* [GenerateFileResource, GenerateUploadFile](./PreProcessors/GENERATE_FILE.md)
* [ImplodeArray](./PreProcessors/IMPLODE_ARRAY.md) (deprecated)
* [LookUpDB](./PreProcessors/LOOK_UP_DB.md)
* [MapFields](./PreProcessors/MAP_FIELDS.md) (deprecated)
* [MapFieldValues](./PreProcessors/MAP_FIELD_VALUES.md) (deprecated)
* [RemoveFields](./PreProcessors/REMOVE_FIELDS.md) (deprecated)
* [RenderContent](./PreProcessors/RENDER_CONTENT.md) (deprecated)
* [SetFieldValue](./PreProcessors/SET_FIELD_VALUE.md) (deprecated)
* [StringToTime](./PreProcessors/STRING_TO_TIME.md) (deprecated)
* [UnsetEmptyFields](./PreProcessors/UnsetEmptyFields.md) (deprecated)
* [XMLMapper](./PreProcessors/XML_MAPPER.md)

The PreProcessor `ValidateXML` validates the XML of the fields in `config.fields`,
optionally against a schema from `config.schema.file` or `config.schema.url`.
A schema URL is loaded only with `http` and `https` and only from a host (and
port) listed in
`$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']`
(no host by default, see [URLs](./PreProcessors/GENERATE_FILE.md#urls)); the
target of each redirect is checked the same way. A schema file is read only
from the directories listed in
`$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']`
(default: `fileadmin/` and `var/import/`, see
[Local files](./PreProcessors/GENERATE_FILE.md#local-files)), also for `EXT:`
paths. A URL, redirect target or file which is not allowed stops the task; a
schema which cannot be loaded throws exception 1646301113.

You may add your own PreProcessors. They **must** implement the PreProcessorInterface and **may** inherit from AbstractInitializer.

PreProcessors for import tasks are configured at the TypoScript path:

```
module.tx_t3importexport.settings.import.tasks.\<task identifier\>.preProcessors
```
The path for export tasks is:
```
module.tx_t3importexport.settings.export.tasks.\<task identifier\>.preProcessors
```
