DataTargetXMLStream
===================

Writes the records (XML of each record, e.g. from the converter
`ArrayToXMLStream`) into one XML document, either to the output or into a
file.

## Configuration

| option                    | type    | description |
| --------------------------| ------- | ----------- |
| config.output             | string  | `file` writes a temporary file; otherwise the XML is written to the standard output on the command line and into the temporary file outside of it, see below |
| config.flush              | bool    | flush the output after each record |
| config.header             | string  | XML declaration (default: `<?xml version="1.0" encoding="UTF-8"?>`) |
| config.rootNodeName       | string  | name of the root element (default: `rows`) |
| config.rootAttributes     | array   | attributes of the root element |
| config.template           | string  | path of a template file; the records replace the placeholder `{{CONTENT}}`, see below |
| config.templateReplace    | array   | values for other placeholders `{{name}}` of the template; `NOW` is replaced by the current date |

### Output

With `output: file`, the XML is written into a temporary file in
`transient/t3import_export/` of the `var` directory. The file is set as info
of the task result, e.g. for the finishers `WriteFile` and
`DownloadFileStream`.

Without `output: file`:

* On the command line, the XML is written to the standard output.
* Outside of the command line, e.g. in the backend module Export or in a task
  started in the scheduler module, the XML is written into the temporary file
  as with `output: file`. Nothing is written into the response. Add the
  finisher [DownloadFileStream](../Components/Finishers/DownloadFileStream.md)
  for a download:

```yaml
target:
  class: "CPSIT\\T3importExport\\Persistence\\DataTargetXMLStream"
finishers:
  download:
    class: "CPSIT\\T3importExport\\Component\\Finisher\\DownloadFileStream"
    config:
      filename: export
      fileExt: xml
      type: application/xml
```

### Template

The template is read only from the directories listed in
`$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']`
(default: `fileadmin/` of the public directory and `import/` of the `var`
directory, see [Local files](../Components/PreProcessors/GENERATE_FILE.md#local-files)),
also for `EXT:` paths. Relative paths are relative to the public directory,
symbolic links are resolved, `..` segments and stream wrappers are refused. A
template which is not allowed stops the task (exception code 1795400201 or
1795400202). Without an existing template, the document is written with
`config.header` and `config.rootNodeName`.

Configurations with a template in another directory (e.g. in an extension)
need this directory in `fileSourceDirectories`; the list replaces the default
list.

### Example

```yaml
target:
  class: "CPSIT\\T3importExport\\Persistence\\DataTargetXMLStream"
  config:
    output: file
    template: fileadmin/import/export-template.xml
    templateReplace:
      date: NOW
```
