..  _configuration:

=============
Configuration
=============

Tasks and sets are configured in YAML files. The TypoScript configuration
(``module.tx_t3importexport.settings``) was removed in version 4.0, see
:ref:`Deprecations <deprecations-typoscript-configuration>`. The command
``t3import-export:convert-typoscript`` converts an existing TypoScript
configuration to YAML.

YAML files in the configured directories
(``$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories']``)
are loaded automatically, see
:ref:`YAML configuration <yaml-configuration-configuring-the-directories>`.
Commands also accept a file with ``--yaml-config``, see
:ref:`Loading YAML configuration <configuration-yaml-config-option>`.

Tasks
=====

Import tasks are described below ``import.tasks``, export tasks below
``export.tasks``:

..  code-block:: yaml

    import:
      tasks:
        event:
          label: Incremental import of events
          description: Imports recent events from foo.com.
          # ...

Identifiers **must** be unique and **must not** contain white space or dots (.)

Each configuration of a task **must** contain the keys

- source
- target

and **may** contain the keys

- label
- description
- initializers
- preProcessors
- converters
- postProcessors
- finishers

If *label* and *description* are set they will appear in the Backend module.
Otherwise only the key is shown.

For *description* HTML markup is allowed.

The keys *initializers*, *preProcessors*, *converters*, *postProcessors* and
*finishers* contain a list of components, which are processed in the given
order. With integer keys (``10``, ``20``), the components run in the order of
the keys, see
:ref:`Deprecations <deprecations-changes-of-cpsitimport-export-core-06>`:

..  code-block:: yaml

          preProcessors:
            - component: processor.value-rules@1
              config:
                # configuration for the first pre-processor
            - component: processor.set-values@1
              config:
                # configuration for the second pre-processor

Sets
====

Import sets are described below ``import.sets``, export sets below
``export.sets``. Identifiers **must** be unique.

Each configuration of a set **must** contain the key

- tasks (comma separated identifiers or a list)

and **may** contain the keys

- label
- description

If label and description are set they will appear in the Backend module.
Otherwise only the key is shown.

Configuration for import set with identifier *fullImport*:

..  code-block:: yaml

    import:
      sets:
        fullImport:
          label: Full Import
          description: This is a really huge import set.
          tasks: event,internet,allTheRest

YAML Configuration
==================

The extension supports modern YAML configuration files that can be loaded via
command line or programmatically. YAML configuration offers better readability
and is easier to manage for complex setups.

Basic YAML Structure
--------------------

..  code-block:: yaml

    import:
      tasks:
        taskName:
          label: "Task Label"
          description: "Task Description"
          source:
            component: "source identifier or class name"
            config:
              # source-specific configuration
          target:
            component: "target identifier or class name"
            config:
              # target-specific configuration
          # Optional component configurations
          initializers:
            - component: "initializer identifier or class name"
              config:
                # initializer configuration
          preProcessors:
            - component: "pre-processor identifier or class name"
              config:
                # preprocessor configuration
          converters:
            - component: "converter identifier or class name"
              config:
                # converter configuration
          postProcessors:
            - component: "post-processor identifier or class name"
              config:
                # postprocessor configuration
          finishers:
            - component: "finisher identifier or class name"
              config:
                # finisher configuration
      sets:
        setName:
          label: "Set Label"
          description: "Set Description"
          tasks: "task1,task2,task3"

    export:
      tasks:
        # export tasks configuration
      sets:
        # export sets configuration

YAML Task Example
-----------------

Complete example of a YAML import task:

..  code-block:: yaml

    import:
      tasks:
        newsImport:
          label: "News Import from CSV"
          description: "Import news articles from external CSV file with field mapping and validation"

          # Initialize by clearing target table
          initializers:
            - component: initializer.truncate-tables@1
              config:
                tables: "tx_news_domain_model_news"

          # Data source configuration
          source:
            component: source.csv@1
            config:
              file: "fileadmin/imports/news.csv"
              delimiter: ";"
              enclosure: "\""

          # Data transformation
          preProcessors:
            - component: processor.value-rules@1
              config:
                rules:
                  - {rule: copy, field: title, from: headline}
                  - {rule: copy, field: bodytext, from: content}
                  - {rule: copy, field: author, from: author_name}
                  - {rule: copy, field: datetime, from: publish_date}
            - component: processor.set-values@1
              config:
                values:
                  pid: 42
            # parses the date with strtotime()
            - component: processor.string-to-time@1
              config:
                fields: "datetime"

          # Target configuration
          target:
            component: DataTargetDB
            config:
              table: "tx_news_domain_model_news"

          # Post-processing (RecreateSlug needs the field pid)
          postProcessors:
            - component: post-processor.recreate-slug@1
              config:
                tableName: "tx_news_domain_model_news"
                slugField: "path_segment"

          # Finalize with cache clearing
          finishers:
            - component: finisher.clear-cache@1
              config:
                pages: "42"

YAML Set Example
----------------

..  code-block:: yaml

    import:
      tasks:
        importCategories:
          label: "Import News Categories"
          source:
            component: source.csv@1
            config:
              file: "fileadmin/imports/categories.csv"
          target:
            component: DataTargetDB
            config:
              table: "sys_category"

        importNews:
          label: "Import News Articles"
          source:
            component: source.csv@1
            config:
              file: "fileadmin/imports/news.csv"
          target:
            component: DataTargetDB
            config:
              table: "tx_news_domain_model_news"

      sets:
        fullNewsImport:
          label: "Complete News Import"
          description: "Import categories first, then news articles to ensure proper relationships"
          tasks: "importCategories,importNews"

Loading YAML Configuration
--------------------------

..  _configuration-yaml-config-option:

Command Line Usage
~~~~~~~~~~~~~~~~~~

The commands ``import-set``, ``export-set``, ``export-task`` and
``config:validate`` load an additional file with ``--yaml-config``:

- The option is only allowed when the command is run directly on the command
  line (``vendor/bin/typo3``). A command that is run by the scheduler task
  **Execute console commands** or by other code fails with the code
  ``1797200101`` if the option is set. Tasks and sets for the scheduler belong
  into the configured directories.
- The file must be inside one of the configured directories
  (``yamlConfigurationDirectories``) or one of their subdirectories; the real
  path counts, symbolic links are resolved (code ``1797200104``). Files in
  subdirectories are not loaded while the extension boots, so they can hold
  tasks that are only loaded on demand.
- The path is relative to the working directory. Stream wrappers
  (``scheme://``), ``EXT:`` paths, ``..`` segments and null bytes are not
  allowed (code ``1797200102``). A file that does not exist fails with the code
  ``1797200103``.

..  code-block:: bash

    # Execute specific set from YAML file
    vendor/bin/typo3 t3import-export:import-set fullNewsImport --yaml-config packages/my_sitepackage/Configuration/ImportExport/OnDemand/news-import.yaml

    # Execute export set from YAML
    vendor/bin/typo3 t3import-export:export-set newsExport --yaml-config packages/my_sitepackage/Configuration/ImportExport/OnDemand/news-export.yaml

    # Execute a single export task from YAML
    vendor/bin/typo3 t3import-export:export-task exportNews --yaml-config packages/my_sitepackage/Configuration/ImportExport/OnDemand/news-export.yaml

Programmatic Loading
~~~~~~~~~~~~~~~~~~~~

..  code-block:: php

    use CPSIT\ImportExportCore\Configuration\YamlConfigurationLoader;
    use CPSIT\ImportExportCore\Service\YamlConfigurationParser;

    $parser = new YamlConfigurationParser();
    $loader = new YamlConfigurationLoader($parser);
    $configuration = $loader->load('/path/to/config.yaml');

    // Structure: ['import' => ['tasks' => ..., 'sets' => ...], 'export' => [...]]

..  _configuration-configuration-validation:

Configuration Validation
========================

The extension validates the configuration of tasks and sets:

Common Validation Rules
-----------------------

1. **Required Fields**: ``source`` and ``target`` are mandatory for all tasks
2. **Class Validation**: All component classes must exist and implement the
   interface of their type
3. **Component Configuration**: Each component checks its configuration
   (``isConfigurationValid()``); an invalid configuration throws an
   ``InvalidConfigurationException`` when the task is created
4. **Identifier Uniqueness**: Task and set identifiers must be unique within
   their scope; a later file with the same identifier is merged into the earlier
   one
5. **Sets**: A set that refers to an undefined task throws an
   ``InvalidConfigurationException``

Most components ignore unknown keys; some reject them, e.g. the rules of
``ValueRulesPreProcessor``. The command ``t3import-export:config:validate``
checks the options of the components against their JSON schemas and reports
unknown options as well, see :ref:`Schemas <schemas>`.

..  _configuration-environment-specific-configuration:

Environment-Specific Configuration
==================================

Development Configuration
-------------------------

..  code-block:: yaml

    # development.yaml
    import:
      tasks:
        debugTask:
          label: "Debug Import Task"
          source:
            component: source.csv@1
            config:
              file: "fileadmin/dev/test-data.csv"
          target:
            component: target.null@1

Production Configuration
------------------------

..  code-block:: yaml

    # production.yaml
    import:
      tasks:
        productionImport:
          label: "Production Data Import"
          initializers:
            - component: initializer.truncate-tables@1
              config:
                tables: "target_table"
          source:
            component: source.csv@1
            config:
              # absolute path in an allowed directory (default: var/import/)
              file: "/var/www/html/var/import/production-data.csv"
          target:
            component: DataTargetDB
            config:
              table: "target_table"
          finishers:
            - component: finisher.clear-cache@1
              config:
                all: 1

Best Practices
==============

Configuration Management
------------------------

1. **Separate Environments**: Use different configuration files for
   dev/staging/production
2. **Version Control**: Store configuration files in version control
3. **Documentation**: Document complex transformations and business logic
4. **Modular Design**: Break complex imports into smaller, manageable tasks

..  _configuration-security-considerations:

Security Considerations
-----------------------

1. **Files and URLs**: Files are read and written only in the allowed
   directories, URLs are loaded only from the allowed hosts, see
   :ref:`Files <persistence-files>`
2. **Database Access**: Limit database permissions for import/export operations;
   SQL in options (e.g. ``where`` of ``DeleteFromTable`` and ``UpdateTable``,
   ``condition`` of ``LookUpDB``, and the deprecated ``where`` string, ``join``
   and ``groupBy`` of ``DataSourceDB``) is used as it is, so configurations must
   come from trusted sources
3. **Components**: With the extension setting ``allowClassNames`` off, the keys
   ``class`` and ``component`` accept only registered components (identifiers
   and short names). This is a hardening switch, not a security boundary:
   options such as ``targetClass`` still take class names, and registered
   components can write into any table or file; see
   :ref:`Components of other extensions <developer-components-extension-setting-allowclassnames>`
4. **Validation**: Always validate external data before processing
5. **Logging**: Enable appropriate logging for audit trails

Performance Optimization
------------------------

1. **Memory Management**: The records of a task (except queue sources) are
   read before they are processed; split large datasets with a queue (``limit`` of
   ``DataSourceQueue``)
2. **Batch Processing**: The processor writes in batches of 100 records;
   ``DataTargetDB`` commits one transaction per batch
3. **Index Usage**: Ensure proper database indexes for lookups
4. **Cache Management**: Clear only necessary caches in finishers
