Finisher DownloadFileStream
===========================

Sends the file of the result as download and ends the request. The file is
the temporary file of a file target, e.g. `DataTargetXMLStream` with
`output = file` or `DataTargetFileStream`.

Only files in the directory of the temporary files are sent
(`transient/t3import_export/` of the var directory, see
[Temporary files](../../Persistence/DataTargetXMLStream.md#temporary-files)).
Symbolic links are resolved. Another existing file stops the task (exception
code 1795600102). If the result has no file (e.g. `DataTargetXMLStream`
without `output = file` on the command line), the finisher does nothing.

Output which TYPO3 buffered before is discarded, so that only the file is
sent. If output was sent already (headers sent), the task stops (exception
code 1795600103). The file is deleted after it was sent. The request ends after the download:
finishers after `DownloadFileStream` and further tasks of a set are not
processed.

## Configuration

| option   | type   | description |
| -------- | ------ | ----------- |
| type     | string | content type (default: `application/octet-stream`) |
| filename | string | file name without extension (default: `file_<timestamp>`); `"` and `\` are escaped in the header |
| fileExt  | string | extension of the file name (default: `.dat`) |

The response has the header `X-Content-Type-Options: nosniff`.

### Example

```
module.tx_t3importexport.settings.export.tasks.exampleTask {
  target {
    class = CPSIT\T3importExport\Persistence\DataTargetXMLStream
    config.output = file
  }
  finishers {
    10 {
      class = CPSIT\T3importExport\Component\Finisher\DownloadFileStream
      config {
        type = application/xml
        filename = export
        fileExt = xml
      }
    }
  }
}
```
