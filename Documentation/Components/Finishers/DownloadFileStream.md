Finisher DownloadFileStream
===========================

Sends the file of a file target (e.g. `DataTargetXMLStream` with
`output = file`) as download and ends the request.

The file is taken from the info of the task result. Only temporary files of
the file targets are sent: files in the directory `transient/t3import_export/`
of the `var` directory of TYPO3 (see `TemporaryFileDirectory`). Symbolic links
are resolved, stream wrappers and control characters are refused.

* If the result has no file, the finisher returns `false` and sends nothing.
* If the file exists but is not in this directory, the task stops (exception
  code 1795400702).
* If headers have already been sent, the task stops (exception code
  1795400701).

Before the file is sent, all output buffers are discarded. The response has
the header `X-Content-Type-Options: nosniff`. The file is deleted after it has
been sent, also if the client aborts the request.

### Configuration

| option          | type   | description |
| --------------- | ------ | ----------- |
| config.type     | string | content type (default: `application/octet-stream`) |
| config.filename | string | file name of the download without extension (default: `file_<timestamp>`); `"` and `\` are escaped |
| config.fileExt  | string | extension of the download (default: `.dat`) |

### Example

```
module.tx_t3importexport.settings.export.tasks.exampleTask {
  target {
    class = CPSIT\T3importExport\Persistence\DataTargetXMLStream
    config.output = file
  }
  finishers.10 {
    class = CPSIT\T3importExport\Component\Finisher\DownloadFileStream
    config {
      type = application/xml
      filename = export
      fileExt = xml
    }
  }
}
```

### Temporary files

The file targets `DataTargetFileStream` and `DataTargetXMLStream` write
temporary files with random names into `transient/t3import_export/` of the
`var` directory (in Composer installations outside of the public directory).
Up to version 2.0.6 they were written to `typo3temp/tx_importexport_/` of the
public directory. Files which are not sent or moved by a finisher (e.g.
`DownloadFileStream`, `WriteFile`) stay in the directory. Remaining files in
`typo3temp/tx_importexport_/` of the public directory from older versions
should be deleted.

In installations without Composer, the `var` directory is
`typo3temp/var/` of the public directory; it is protected by the default deny
rules of the web server configuration of TYPO3 (e.g. `.htaccess`).
