..  _components-postprocessor:

==============
Post Processor
==============

PostProcessors are performed for *each record* of a task *after* Initializers,
PreProcessors and Converters and *before* Finishers. They receive their
configuration and an object (or array containing the **current** record).

PostProcessors are optional. You may configure as many as you need.

Available PostProcessors:

- :ref:`GenerateFileReference <components-postprocessors-generatefilereferenc>`
- :ref:`RecreateSlug <components-postprocessors-recreateslug>`
- SetHiddenProperties
- :ref:`SetL10nParent <components-postprocessors-setl10nparent>` (deprecated
  since 4.5, use the pre-processor ``LookupPreProcessor`` of the core)
- :ref:`TranslateObject <components-postprocessors-translateobject>`

You may add your own PostProcessors. They **must** implement the
PostProcessorInterface and **may** inherit from AbstractPostProcessor.

PostProcessors are configured as a list below ``postProcessors`` of a task
(``import.tasks.<task identifier>.postProcessors`` or
``export.tasks.<task identifier>.postProcessors``):

..  code-block:: yaml

    import:
      tasks:
        exampleTask:
          postProcessors:
            - class: "Vendor\\Extension\\Component\\MyComponent"
              config:
                # configuration of the component

..  toctree::
    :hidden:
    :titlesonly:
    :glob:

    PostProcessors/*
