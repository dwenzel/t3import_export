Finisher ValidateXML
====================

Validates XML. The XML is loaded from a resource (file or URL).
Note: This finisher will **not** stop the execution of the current task, if validation fails. Instead a message is logged. (see: _Messages_)

## Examples

### Validate XML from file 
```
module.tx_t3importexport.settings.import.tasks.exampleTask {
  preProcessors.20 {
    class = CPSIT\T3importExport\Component\Finisher\ValidateXML
    config {
      file = fileadmin/foo/bar/Export.xml
    }
  }
}
```
### Validate XML from URL

The host (here `typo3.org`) must be an allowed host, see below.

```
module.tx_t3importexport.settings.import.tasks.exampleTask {
  preProcessors.20 {
    class = CPSIT\T3importExport\Component\Finisher\ValidateXML
    config {
      url = https://typo3.org/xml-feeds/rss.xml
    }
  }
}
```
### Options
| option                    | type    | required |description         |
| --------------------------| ------- |-----------|----------- |
| config.url                | string  | *       | URL where to fetch XML from. Protocol must be present. Only `http` and `https` URLs of a host in `allowedHosts` are loaded, see below. |
| config.file               | string  | *       | Path to XML file. Allowed are absolute and relative path which can be reached by the script. `EXT:extension_name/path` expressions are evaluated.|
| config.schema.file        | string  |         | Path to an XML schema (XSD) to validate against. Included schemas (`xs:include`, `xs:import`) must be `xsd` files below the directory of this schema; URLs are not allowed. A missing or empty schema file is logged as error 1508914547. |

\* **config.url** or **config.file** One of them must be set (see below)

URLs are loaded only with `http` and `https` and only from a host (and port)
listed in
`$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']`
(no host by default, see [URLs](../PreProcessors/GENERATE_FILE.md#urls)). The
target of each redirect is checked the same way. A URL or redirect target which
is not allowed stops the task (exception code 1795400203 or 1795400204). A URL
which cannot be loaded (HTTP error, more than 5 redirects, redirect from https
to http) is logged as error 1508914547.

Files (`config.file`, `config.schema.file`) are read only from the directories
listed in
`$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']`
(default: `fileadmin/` of the public directory and `import/` of the `var`
directory, see [Local files](../PreProcessors/GENERATE_FILE.md#local-files)),
also for `EXT:` paths; symbolic links are resolved. Other files stop the task
(exception code 1795400201 or 1795400202). A value of `config.file` with a
scheme (`scheme://...`) is treated as URL and checked like `config.url`.

### Validation

The document is read completely and validated against the DTD of the
document (libxml option `LIBXML_DTDVALID`) and, with `config.schema.file`,
against the schema:

* Without a schema, a document without `DOCTYPE` is reported as invalid
  (notice 1508776068, "no DTD found"), so configure a schema for documents
  without DTD.
* With a schema, the result of the schema validation counts; a missing DTD
  does not make the document invalid.
* External DTDs and external entities are not loaded. Without a schema, a
  document whose `DOCTYPE` refers to an external DTD is reported as invalid.

### Messages

**Notices**

| ID          | title               | message                     | additional information             |
| ------------|---------------------|-------------------------|--------------------------|
| 1508776068  | Validation failed   | XML is invalid. There were [count] errors.| Validation errors|
| 1508914030  | Validation succeed  | XML is valid.           |    |

**Errors**

| ID          | title               | message                 |
| ------------|---------------------|-------------------------|
| 1508774170  | Invalid type for target schema | config['target']['schema'] must be a string, [type] given.] |
| 1508914547  | Empty resource                 | Could not load resource or resource empty |

