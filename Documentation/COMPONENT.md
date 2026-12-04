Components
==========

Import and export tasks are performed by the data transfer processor of
`cpsit/import-export-core`.

Each task has a data source and target and may request sub-tasks which will be
performed by components.

Currently the following types of components are implemented:

* [Initializers](./Components/INITIALIZER.md)
* [PreProcessors](./Components/PREPROCESSOR.md)
* [Converters](./Components/CONVERTER.md)
* [PostProcessors](./Components/POSTPROCESSOR.md)
* [Finishers](./Components/FINISHER.md)

A set of standard components is included. You may write your own components and
include them by configuration (YAML).

There exist interfaces for each type of component. Your custom class **must**
implement one of them.

Please see [Overview](./OVERVIEW.md) for the general application flow.
A more in-depth description of components can be found in the correspondent
sections linked above. There are references for single components too.

## Identifiers

Components can be referenced by their class name or by a short identifier
(`<role>.<name>@<major version>`), in `class` or in its synonym `component`
([#229](https://github.com/dwenzel/t3import_export/issues/229)):

```yaml
preProcessors:
  10:
    class: processor.set-values@1
    config:
      values: { pid: 12 }
  20:
    class: "CPSIT\\T3importExport\\Component\\PreProcessor\\LookUpDB"
```

The components of `cpsit/import-export-core` have identifiers such as
`source.database@1`, `processor.set-values@1` or `target.queue@1` (see the
documentation of the core). The components of the extension:

| Identifier | Class |
|---|---|
| `initializer.delete-from-table@1` | `Component\Initializer\DeleteFromTable` |
| `initializer.insert-multiple@1` | `Component\Initializer\InsertMultiple` |
| `initializer.truncate-tables@1` | `Component\Initializer\TruncateTables` |
| `initializer.update-table@1` | `Component\Initializer\UpdateTable` |
| `processor.file-resource@1` | `Component\PreProcessor\GenerateFileResource` |
| `processor.upload-file@1` | `Component\PreProcessor\GenerateUploadFile` |
| `processor.lookup-db@1` | `Component\PreProcessor\LookUpDB` |
| `converter.domain-object@1` | `Component\Converter\ArrayToDomainObject` |
| `converter.xml-stream@1` | `Component\Converter\ArrayToXMLStream` |
| `post-processor.file-reference@1` | `Component\PostProcessor\GenerateFileReference` |
| `post-processor.recreate-slug@1` | `Component\PostProcessor\RecreateSlug` |
| `post-processor.set-hidden-properties@1` | `Component\PostProcessor\SetHiddenProperties` |
| `post-processor.l10n-parent@1` | `Component\PostProcessor\SetL10nParent` |
| `post-processor.translate-object@1` | `Component\PostProcessor\TranslateObject` |
| `finisher.clear-cache@1` | `Component\Finisher\ClearCache` |
| `finisher.download-file@1` | `Component\Finisher\DownloadFileStream` |
| `finisher.move-file@1` | `Component\Finisher\MoveFile` |
| `finisher.write-file@1` | `Component\Finisher\WriteFile` |
| `source.extbase-repository@1` | `Persistence\DataSourceDynamicRepository` |
| `target.extbase-repository@1` | `Persistence\DataTargetRepository` |
| `target.file-stream@1` | `Persistence\DataTargetFileStream` |
| `target.xml-stream@1` | `Persistence\DataTargetXMLStream` |

The classes are in the namespace `CPSIT\T3importExport\`. Adapters on
components of the core (`DataSourceDB`, `DataTargetDB`, `DataSourceQueue`,
`DataTargetQueue`) and deprecated classes have no identifier; reference
them by class name.

The TYPO3 database adapters `DataSourceDB` and `DataTargetDB` are not the
same as the core components `source.database@1` and `target.database@1`
(`DataSourceDBAL`, `DataTargetDBAL`), which have other defaults and options:

* the default `idField` of `DataTargetDBAL` is `id`, the one of `DataTargetDB`
  `uid`;
* the core uses the connection `default` unless `connection` is set; the
  adapters use the connection of the table mapping of TYPO3;
* only the adapters accept the options of earlier versions (e.g. SQL
  strings in `DataSourceDB`, `unsetKeys` and `skip` in `DataTargetDB`),
  records with `__identity`, and convert values to the types of their
  columns.

The identifiers of the extension have no vendor segment
(`<role>.<name>@<major>`). Such identifiers are coordinated with the core:
they are reserved for the core and for packages maintained together with
it.

Own components get an identifier with the attribute `#[AsComponent]` of the
core. Other extensions and packages must use a vendor segment, e.g.
`#[AsComponent('processor.acme.my-processor@1')]`, so that their
identifiers do not collide with others. The attribute
works for classes that are services of the TYPO3 container with
`autoconfigure: true` (the default in `Services.yaml` of most extensions).
An identifier that is registered twice fails when the container is built.

## Disable Components
Any component can be disabled with the option `disable` in its `config`,
including the components of `cpsit/import-export-core`.

### Manually
```yaml
import:
  tasks:
    example:
      finishers:
        30:
          class: 'FooFinisher'
          config:
            disable: 1
```
`disable: 1` and `disable: true` disable the finisher with key `30`.

### By Message
```yaml
          config:
            disable:
              if:
                result:
                  hasMessage: '12345,9876'
```
Disables the component if the task result has a message with one of the IDs
`12345` or `9876`. Messages are added to the task result by components. For
instance the finisher `ValidateXMLFinisher` adds the message with the ID `1508776068` when
the validation fails.

### By Expression
```yaml
          config:
            disable:
              expression: "record['type'] == 'news'"
```
The expression is evaluated with the
[Symfony ExpressionLanguage](https://symfony.com/doc/current/reference/formats/expression_language.html).
The component is disabled if the result is true. Variables:

* `record`: the current record (array). Use `??` for fields that may be
  missing: `(record['hidden'] ?? 0) == 1`
* `result`: the task result or `null`, e.g. `result != null and result.hasMessageWithId(12345)`

An invalid expression throws an `InvalidConfigurationException`.

### Content objects (removed)
Content objects (`disable = TEXT`) are not supported any more since version
4.0 ([#75](https://github.com/dwenzel/t3import_export/issues/75)). A component
with such a configuration throws an `InvalidConfigurationException` (code
1794781862). Use an expression instead.
