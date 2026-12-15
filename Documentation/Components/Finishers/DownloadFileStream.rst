..  _components-finishers-downloadfilestream:

===========================
Finisher DownloadFileStream
===========================

..  list-table::
    :header-rows: 1

    *   - Identifier
        - Class

    *   - ``finisher.download-file@1``
        - ``CPSIT\T3importExport\Component\Finisher\DownloadFileStream``

Sends the file of the task result to the browser and ends the request. It is
meant for export tasks in the backend module, with a target that writes a
temporary file (``DataTargetFileStream``, ``DataTargetXMLStream`` with
``output: file``). The location of the file is taken from the info of the task
result. If there is no such file, nothing is sent.

Use it as the last finisher: the request ends after the file was sent, so
finishers after it are not run.

Only temporary files of the export are sent: regular files in
``transient/t3import_export/`` of the var directory (symbolic links resolved).
The file is deleted after it was sent, also if the download is aborted. An
existing file in another directory is not sent: the finisher throws an
``InvalidArgumentException`` (code 1797200301). If the headers of the response
were already sent, it throws a ``RuntimeException`` (code 1797200302). Output
buffers are removed before the file is sent; the response has the header
``X-Content-Type-Options: nosniff``. Without file, nothing is sent and the
finisher returns ``true``.

A temporary file is only deleted by this finisher or moved by ``WriteFile``.
Without one of them, e.g. with a target that writes a file on the command line,
the files stay in ``transient/t3import_export/`` of the var directory; delete
old files there regularly, e.g. with a scheduler task or a cron job.

The var directory is ``var/`` of the project in Composer installations and
``typo3temp/var/`` of the public directory otherwise, which the default web
server configurations of TYPO3 deny. Temporary files of versions before 4.0 in
``typo3temp/tx_importexport_/`` of the public directory are not used any more
and should be deleted.

Example
-------

..  code-block:: yaml

    export:
      tasks:
        example:
          # [...]
          finishers:
            - component: finisher.download-file@1
              config:
                type: "application/xml"
                filename: "news_feed"
                fileExt: "xml"

Options
-------

..  list-table::
    :header-rows: 1

    *   - option
        - type
        - required
        - default
        - description

    *   - config.type
        - string
        - no
        - ``application/octet-stream``
        - content type of the response

    *   - config.filename
        - string
        - no
        - ``file_`` and the time
        - file name without extension

    *   - config.fileExt
        - string
        - no
        - ``.dat``
        - file extension, with or without leading dot
