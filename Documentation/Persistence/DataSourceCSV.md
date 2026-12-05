DataSourceCSV
=============

Reads data from CSV sources into an array of records.  

**Note:** Current implementation handles only small to medium data sizes. Depending on your environment large imports may hit memory or time limits.


## Configuration
In order to keep the configuration lean a few defaults are assumed.
* First line contains field names
* fields are separated by comma `,`
* fields are enclosed by quotation marks `"`
* special characters are escaped by a backslash `\ `

## required
* **class** fully qualified class name, i.e. *CPSIT\T3importExport\Persistence\DataSourceCSV*
* **config.url** or **config.file** One of them must be set (see below)
* **config.url** *string* URL where to fetch CSV file from. Protocol must be present.
  Only `http` and `https` URLs are loaded, and only from a host (and port) listed in
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']`
  (no host by default, see [URLs](../Components/PreProcessors/GENERATE_FILE.md#urls)). The target of each redirect
  is checked the same way. A URL or redirect target which is not allowed stops the
  task (exception code 1795400203 or 1795400204). A URL which cannot be loaded (HTTP
  error, more than 5 redirects, redirect from https to http) gives no records.
* **config.file** *string* Path to CSV file, absolute or relative to the public directory.
  `EXT:extension_name/path` expressions are evaluated. The file must be inside a
  directory listed in
  `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']`
  (default: `fileadmin/` of the public directory and `import/` of the `var`
  directory, see [Local files](../Components/PreProcessors/GENERATE_FILE.md#local-files)), also for `EXT:` paths;
  symbolic links are resolved. Other files stop the task (exception code 1795400201
  or 1795400202). A value with a scheme (`scheme://...`) is treated as URL and
  checked like `config.url`.

## optional
| property               | type   | default | description       | 
| -----------------------|:------:|---------|-------------------|
| **config.fields**      | string | none    | A comma separated list of field names. If set, the first line **must not** contain field names and will be interpreted as record |
| **config.delimiter**   | char   | `,`     | Field delimiter character |
| **config.enclosure**   | char   | `"`     | Field enclosure character |
| **config.escape**      | char   | `\ `    | Escape character |

### Example

#### Simple
Read items from local file:
```
module.tx_t3importexport.settings.import.tasks.exampleTask {
  source {
    class = CPSIT\T3importExport\Persistence\DataSourceCSV
    config {
      file = fileadmin/import/path.csv
    }
  }
}
```
#### Extended
```
module.tx_t3importexport.settings.import.tasks.exampleTask {
  source {
    class = CPSIT\T3importExport\Persistence\DataSourceCSV
    config {
      file = fileadmin/import/path.csv
      fields = foo,bar,baz
      delimiter = ;
      enclosure = $
      escape = %
    }
  }
}
```

