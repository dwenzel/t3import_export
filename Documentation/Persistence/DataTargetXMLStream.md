DataTargetXMLStream
===================

Writes the records (XML of each record, e.g. from the converter
`ArrayToXMLStream`) into one XML document, either to the output or into a
file.

## Configuration

| option                    | type    | description |
| --------------------------| ------- | ----------- |
| config.output             | string  | `file` writes a file; otherwise see [Output](#output) |
| config.flush              | bool    | flush the output after each record |
| config.header             | string  | XML declaration (default: `<?xml version="1.0" encoding="UTF-8"?>`) |
| config.rootNodeName       | string  | name of the root element (default: `rows`) |
| config.rootAttributes     | array   | attributes of the root element |
| config.template           | string  | path of a template file; the records replace the placeholder `{{CONTENT}}`, see below |
| config.templateReplace    | array   | values for other placeholders `{{name}}` of the template; `NOW` is replaced by the current date |

### Output

With `output = file`, the document is written into a temporary file in
`transient/t3import_export/` of the `var` directory. The file is set as info
of the task result for finishers like `WriteFile` or `DownloadFileStream`.
In installations without Composer, the `var` directory is `typo3temp/var/` of
the public directory, protected by the default deny rules of the web server
configuration of TYPO3. Files of older versions in `typo3temp/tx_importexport_/`
of the public directory should be deleted.

Without `output = file`, the document is written to the output
(`php://output`) only on the command line. In all other requests (e.g. the
backend module or tasks started in the scheduler module), it is written into
a temporary file as with `output = file`. If the result has no records, the
file is deleted and no file is set as info of the result. Add the finisher
`DownloadFileStream` to send it as download, or `WriteFile` to store it.

Up to version 2.0.6, the document was always written to the output without
`output = file`, also into the HTML response of the backend module. Since
2.0.7 it is no longer written into the response of web requests.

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

```
module.tx_t3importexport.settings.export.tasks.exampleTask {
  target {
    class = CPSIT\T3importExport\Persistence\DataTargetXMLStream
    config {
      output = file
      template = fileadmin/import/export-template.xml
      templateReplace.date = NOW
    }
  }
}
```
