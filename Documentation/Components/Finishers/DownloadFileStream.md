Finisher DownloadFileStream
===========================

Sends the file of the task result as download, deletes the file and ends the
request. Use it in the backend module after the target `DataTargetFileStream`
or `DataTargetXMLStream` (which writes a file outside of the command line or
with `output: file`).

Only files written by these targets are sent: the info of the task result
must be the file object set by the target, and the real path of the file
(symbolic links resolved) must be a regular file inside the temporary
directory of the targets (`transient/t3import_export/` of the `var`
directory). An existing file outside of this directory stops the task
(exception code 1795400301). If the result has no file, nothing is sent and
the finisher returns `false`. If headers have already been sent, the task
stops (exception code 1795400302). Buffered output is discarded before the
file is sent, and the response has the header `X-Content-Type-Options:
nosniff`. The file is deleted after sending, also if the client aborts the
download.

In installations without Composer, the `var` directory is
`typo3temp/var/` of the public directory; it is protected by the default
web server rules of TYPO3, which deny access to it.

```yaml
finishers:
  download:
    class: CPSIT\T3importExport\Component\Finisher\DownloadFileStream
    config:
      filename: export
      fileExt: xml
      type: application/xml
```

* **filename** *string* name of the file without extension (default:
  `file_<timestamp>`)
* **fileExt** *string* extension of the file (default: `.dat`)
* **type** *string* content type (default: `application/octet-stream`)
