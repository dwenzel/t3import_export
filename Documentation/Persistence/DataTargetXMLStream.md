DataTargetXMLStream
===================

Writes the records (XML of each record, e.g. from the converter
`ArrayToXMLStream`) into one XML document, either to the output or into a
file.

## Configuration

| option                    | type    | description |
| --------------------------| ------- | ----------- |
| config.output             | string  | `file` writes a temporary file, otherwise the XML is written to the output on the command line and into a temporary file in web requests, see below |
| config.flush              | bool    | flush the output after each record |
| config.header             | string  | XML declaration (default: `<?xml version="1.0" encoding="UTF-8"?>`) |
| config.rootNodeName       | string  | name of the root element (default: `rows`) |
| config.rootAttributes     | array   | attributes of the root element |
| config.template           | string  | path of a template file; the records replace the placeholder `{{CONTENT}}`, see below |
| config.templateReplace    | array   | values for other placeholders `{{name}}` of the template; `NOW` is replaced by the current date |

### Output

Without `output = file`:
- On the command line (console commands, scheduler via cron), the XML is
  written to the standard output.
- In a web request (e.g. the backend module, or a task started in the
  scheduler module), the XML is written into a temporary file as with
  `output = file`. It is not written into the response. Use the finishers
  `WriteFile` or `DownloadFileStream` to store or download it.

Earlier versions wrote the XML into the response of a web request, in front
of the HTML of the backend module.

### Temporary files

With `output = file` (and in web requests), the XML is written into a
temporary file in `transient/t3import_export/` of the var directory. The file
name is random. In Composer installations the var directory (`var/`) is
outside of the public directory. In other installations it is
`typo3temp/var/` of the public directory, which the default web server
configuration of TYPO3 (`.htaccess`, nginx rules) denies. The finishers
`WriteFile` (moves the file into a storage) and `DownloadFileStream` (sends
and deletes it) use this file. A file which is not used by a finisher stays
in the directory.

Earlier versions wrote the temporary files into `typo3temp/tx_importexport_/`
of the public directory. Delete this directory and the files in it after
the update.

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
