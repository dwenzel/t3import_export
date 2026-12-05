..  _components-finisher:

========
Finisher
========

Finishers are performed after all Initializers, PreProcessors, Converters and
PostProcessors. Finishers of the extension receive their configuration, an empty
array of records (the processor of ``cpsit/import-export-core`` does not pass
the records to them) and the task result (``TaskResult`` of the core).

Finishers are optional. You may configure as many as you need.

Available Finishers:

- :ref:`ClearCache <components-finishers-clearcache>`
- :ref:`DownloadFileStream <components-finishers-downloadfilestream>`
- :ref:`MoveFile <components-finishers-movefile>`
- :ref:`WriteFile <components-finishers-writefile>`
- :ref:`ValidateXMLFinisher <components-finishers-validatexml>` (core; replaces
  the deprecated ``ValidateXML``)

You may add your own Finishers. They **must** implement the FinisherInterface
and **may** inherit from AbstractFinisher.

Since ``cpsit/import-export-core`` 0.8, a finisher whose ``process()`` returns
``false`` fails the task (``LegacyFinisherFailedException``, code 1794800004):
the finishers after it do not run. Return ``true`` unless the task should fail.
The finishers of the extension return ``true`` and log problems as messages,
e.g. ``MoveFile`` for a missing source file (error 1509023738).

Finishers are configured as a list below ``finishers`` of a task
(``import.tasks.<task identifier>.finishers`` or
``export.tasks.<task identifier>.finishers``):

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          finishers:
            - class: "Vendor\\Extension\\Component\\MyComponent"
              config:
                # configuration of the component

..  toctree::
    :hidden:
    :titlesonly:
    :glob:

    Finishers/*
