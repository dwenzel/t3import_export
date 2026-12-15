..  _start:

=============================
Import & Export Documentation
=============================

..  image:: https://img.shields.io/badge/TYPO3-14.3-blue.svg?style=flat-square
    :alt: TYPO3 14.3
    :target: https://get.typo3.org/version/14

..  image:: https://img.shields.io/badge/PHP-8.3%20%7C%208.4-blue.svg?style=flat-square
    :alt: PHP 8.3 | 8.4
    :target: https://www.php.net/

Table of Contents
=================

📋 Getting Started
------------------

- :ref:`Overview <start-overview>`
- :ref:`Installation <install>`
- :ref:`Quick Start Guide <start-quick-start-guide>`
- :ref:`System Requirements <start-system-requirements>`

🏗️ Core Concepts
----------------

- :ref:`Architecture Overview <overview>`
- :ref:`Configuration <configuration>`
- :ref:`Tasks and Sets <start-tasks-and-sets>`
- :ref:`Processing Flow <start-processing-flow>`

🔧 Configuration
----------------

- :ref:`Deprecations <deprecations>`
- :ref:`YAML Configuration <start-yaml-configuration>`
- :ref:`Environment-Specific Configuration <configuration-environment-specific-configuration>`
- :ref:`Configuration Examples <start-configuration-examples>`

🧩 Components
-------------

- :ref:`Component Overview <component>`
- :ref:`Component Types <start-component-types>`

..  _start-component-types:

Component Types
~~~~~~~~~~~~~~~

- :ref:`Initializers <components-initializer>` - Pre-execution setup

  - :ref:`TruncateTables <components-initializers-truncatetables>`
  - :ref:`DeleteFromTable <components-initializers-deletefromtable>`
  - :ref:`InsertMultiple <components-initializers-insertmultiple>`
  - :ref:`UpdateTable <components-initializers-updatetable>`

- :ref:`PreProcessors <components-preprocessor>` - Data transformation

  - Pre-processors of ``cpsit/import-export-core``, e.g.
    ``ValueRulesPreProcessor``, ``SetValuesPreProcessor``,
    ``CleanPreProcessor``: see
    :ref:`Deprecations <deprecations-deprecated-in-32>`
  - :ref:`LookUpDB <components-preprocessors-look-up-db>` (deprecated, use
    ``LookupPreProcessor``)
  - ``LookupPreProcessor`` (core): see
    `LookupPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/LookupPreProcessor.html>`__
  - ``TargetIdPreProcessor``, ``ResolveReferencePreProcessor`` (core): see
    :ref:`ID map <persistence-idmap>`
  - :ref:`EvaluateExpressionsPreProcessor <components-preprocessors-evaluate-expressions>`
    (core)
  - :ref:`ValidateXMLPreProcessor <components-preprocessors-validate-xml>`
    (core)
  - :ref:`XMLMapperPreProcessor <components-preprocessors-xml-mapper>` (core)

- :ref:`Converters <components-converter>` - Format transformation

  - :ref:`ArrayToDomainObject <components-converters-arraytodomainobject>`

- :ref:`PostProcessors <components-postprocessor>` - Object enhancement

  - :ref:`GenerateFileReference <components-postprocessors-generatefilereferenc>`
  - :ref:`SetL10nParent <components-postprocessors-setl10nparent>` (deprecated,
    use ``LookupPreProcessor``)
  - :ref:`TranslateObject <components-postprocessors-translateobject>`
  - :ref:`RecreateSlug <components-postprocessors-recreateslug>`

- :ref:`Finishers <components-finisher>` - Post-execution tasks

  - :ref:`ClearCache <components-finishers-clearcache>`
  - :ref:`ValidateXMLFinisher <components-finishers-validatexml>` (core)
  - :ref:`MoveFile <components-finishers-movefile>`
  - :ref:`WriteFile <components-finishers-writefile>`
  - :ref:`DownloadFileStream <components-finishers-downloadfilestream>`

💾 Data Sources & Targets
-------------------------

- :ref:`Data Persistence Overview <persistence>`
- **Data Sources**

  - :ref:`CSV Files <persistence-datasourcecsv>`
  - :ref:`XML Files <persistence-datasourcexml>`
  - :ref:`Database <persistence-datasourcedb>`
  - :ref:`Queue <persistence-queue-datasourcequeue>`
  - Repository (``DataSourceDynamicRepository``, not documented yet)

- **Data Targets**

  - :ref:`Database <persistence-datatargetdb>`
  - :ref:`Queue <persistence-queue-datatargetqueue>`
  - :ref:`CSV Files <persistence-datatargetcsv>`
  - XML Streams, Repository, File Streams (``DataTargetXMLStream``,
    ``DataTargetRepository``, ``DataTargetFileStream``, not documented yet)

- :ref:`ID map and state components <persistence-idmap>`
- :ref:`Files: paths and URLs <persistence-files>`

🔌 Services & Utilities
-----------------------

- :ref:`Database Connection Service <service-databaseconnectionservice>`
- :ref:`Configuration Validation <configuration-configuration-validation>`
- :ref:`JSON schemas and configuration check <schemas>`

🚀 Execution Methods
--------------------

- :ref:`Backend Module <start-backend-module>`
- :ref:`Command Line Interface <start-command-line-interface>`
- :ref:`Scheduler Integration <start-scheduler-integration>`
- :ref:`Queue Processing <persistence-queue>`

🛠️ Development
--------------

- :ref:`Development Guide <development>`
- :ref:`Components and the core library <core-migration>`
- :ref:`Creating Custom Components <component>`
- :ref:`Components of other extensions <developer-components>`: registering,
  identifiers, versioning, setting ``allowClassNames``
- :ref:`Testing <development-testing>`
- :ref:`Contributing <start-contributing>`

📚 Examples & Use Cases
-----------------------

- :ref:`Common Use Cases <start-common-use-cases>`
- :ref:`Configuration Examples <start-configuration-examples>`
- :ref:`Migration from earlier versions <deprecations-migration>`
- :ref:`Troubleshooting <start-troubleshooting>`

🔍 Reference
------------

- :ref:`YAML Configuration Reference <yaml-configuration>`
- :ref:`API Documentation <start-api-documentation>`

--------------

..  _start-overview:

Overview
========

The **Import & Export** extension provides a comprehensive, flexible framework
for importing and exporting data in TYPO3 14.3. It supports multiple data
formats, sources, and destinations with powerful transformation capabilities
through a modular component architecture.

Key Features
------------

- **Multiple Data Formats**: CSV, XML, Database, Repository objects
- **Flexible Architecture**: Modular component system for data transformation
- **TYPO3 14.3**: Compatible with TYPO3 14.3 LTS
- **Command Line Support**: CLI execution for automation and scheduling
- **Backend Integration**: User-friendly backend module interface
- **YAML Configuration**: Tasks and sets are configured in YAML files
- **Queue System**: Asynchronous processing capabilities
- **Multi-language Support**: Localization and translation workflows

..  _start-quick-start-guide:

Quick Start Guide
=================

1. Installation
---------------

..  code-block:: bash

    composer require cpsit/t3import_export

In Composer mode the extension is active after installation. Update the database
schema afterwards (``vendor/bin/typo3 extension:setup``).

2. Basic Configuration
----------------------

Create a YAML file in one of the configured directories (see
:ref:`YAML configuration <yaml-configuration>`) with an import task:

..  code-block:: yaml

    import:
      tasks:
        newsImport:
          label: "News Import"
          description: "Import news from CSV file"
          source:
            component: source.csv@1
            config:
              file: "fileadmin/imports/news.csv"
              delimiter: ","
              enclosure: "\""
          preProcessors:
            - component: processor.value-rules@1
              config:
                rules:
                  - {rule: copy, field: headline, from: title}
                  - {rule: copy, field: content, from: bodytext}
          target:
            component: DataTargetDB
            config:
              table: "tx_news_domain_model_news"

Components are referenced by identifiers such as ``source.csv@1`` in
``component``; a class name works as well (``class`` is a synonym of
``component``). The TYPO3 database adapter ``DataTargetDB`` has no identifier
and is referenced by class name. See :ref:`Identifiers <component-identifiers>`.

3. Execution
------------

Execute via command line:

..  code-block:: bash

    vendor/bin/typo3 t3import-export:import-task newsImport

Or via YAML configuration:

..  code-block:: bash

    vendor/bin/typo3 t3import-export:import-set newsSet --yaml-config path/to/config.yaml

The file must be inside one of the configured directories, see
:ref:`Loading YAML configuration <configuration-yaml-config-option>`.

..  _start-system-requirements:

System Requirements
===================

- **TYPO3**: 14.3 LTS
- **PHP**: 8.3 or 8.4
- **Dependencies** (installed by Composer):

  - cpsit/import-export-core ^0.12
  - dwenzel/t3extension-tools
  - symfony/expression-language

..  _start-tasks-and-sets:

Tasks and Sets
==============

Tasks
-----

A **Task** is a single import or export operation with:

- One data source
- One data target
- Optional processing components (Initializers, PreProcessors, Converters,
  PostProcessors, Finishers)

Sets
----

A **Set** is a collection of tasks that are executed sequentially. Sets allow
you to:

- Group related operations
- Ensure proper execution order
- Manage complex data workflows

..  _start-processing-flow:

Processing Flow
===============

Each task execution follows this flow:

1. **Read**: The records of all tasks are read from their sources
2. **Initialize**: Execute Initializers (e.g., clear tables, prepare data)
3. **Process Records**: For each record, in batches of 100:

   - Apply PreProcessors (transform data)
   - Apply Converters (change format)
   - Apply PostProcessors (enhance objects)
   - Persist to target

4. **Finalize**: Execute Finishers (e.g., clear cache, validate results)

..  _start-yaml-configuration:

YAML Configuration
==================

Tasks and sets are configured in YAML files:

..  code-block:: yaml

    import:
      tasks:
        taskName:
          label: "Task Label"
          description: "Task Description"
          source:
            component: "source identifier or class name"
            config: {}
          target:
            component: "target identifier or class name"
            config: {}
          # Optional components
          initializers: []
          preProcessors: []
          converters: []
          postProcessors: []
          finishers: []
      sets:
        setName:
          label: "Set Label"
          description: "Set Description"
          tasks: "task1,task2,task3"

Component Types
===============

Initializers
------------

Execute before processing starts. Common uses:

- Clear target tables
- Delete specific records
- Insert default data
- Update table structures

PreProcessors
-------------

Transform raw data before conversion. Common uses:

- Map field names
- Transform field values
- Database lookups
- Data validation and cleaning

Converters
----------

Change data format. Common uses:

- Convert arrays to domain objects
- Generate XML streams
- Transform data structures

PostProcessors
--------------

Enhance processed objects. Common uses:

- Generate file references
- Set localization relationships
- Create URL slugs
- Handle translations

Finishers
---------

Execute after processing completes. Common uses:

- Clear TYPO3 caches
- Validate generated files
- Move files to final location
- Send notifications

..  _start-backend-module:

Backend Module
==============

Access the import/export module in the TYPO3 backend:

1. Navigate to **System > Imports** or **System > Exports**
2. Select a configured task or set
3. Execute it

..  _start-command-line-interface:

Command Line Interface
======================

Available commands:

- ``t3import-export:import-task <taskId>`` - Execute single import task
- ``t3import-export:import-set <setId>`` - Execute import set
- ``t3import-export:export-set <setId>`` - Execute export set
- ``t3import-export:export-task <taskId>`` - Execute single export task
- ``t3import-export:queue:status`` - Show the number of queue items by status,
  list items with ``--queue`` or ``--status``
- ``t3import-export:queue:release --queue <queue>`` (or ``--all``) - Set queue
  items in processing back to new, see :ref:`Queue <persistence-queue-commands>`
- ``t3import-export:components`` - List the registered component identifiers and
  short names (``--role``, ``--format``), see
  :ref:`Components <component-listing-the-components>`
- ``t3import-export:config:validate`` - Check the tasks against the JSON schemas
  of the components (requires ``opis/json-schema``), see
  :ref:`Schemas <schemas>`
- ``t3import-export:convert-typoscript`` - Convert tasks and sets from
  TypoScript to YAML (command line only), see
  :ref:`Deprecations <deprecations-converting-typoscript-settings-to-yaml>`

The commands have the short aliases ``import:task``, ``import:set``,
``export:task``, ``export:set``, ``queue:status`` and ``queue:release``.

Options:

- ``--yaml-config <file>`` - Use YAML configuration file (``import-set``,
  ``export-set``, ``export-task`` and ``config:validate``); the path is
  relative to the working directory, the file must be inside one of the
  configured directories (``yamlConfigurationDirectories``), and the option is
  only allowed on the command line, not in the Scheduler, see
  :ref:`Loading YAML configuration <configuration-yaml-config-option>`

..  _start-scheduler-integration:

Scheduler Integration
=====================

The commands can be run by the TYPO3 Scheduler:

1. Create a new Scheduler task of the type **Execute console commands**
2. Select a command, e.g. ``t3import-export:import-set``
3. Enter the task or set identifier as argument
4. Set the execution schedule

``t3import-export:convert-typoscript`` is not offered by the Scheduler. The
option ``--yaml-config`` is refused in the Scheduler; the tasks and sets must be
in the configured directories.

..  _start-common-use-cases:

Common Use Cases
================

Content Migration
-----------------

- Migrate from legacy CMS systems
- Update database structures
- Transform content formats
- Synchronize multi-site content

Data Integration
----------------

- Import from external APIs
- Synchronize with ERP systems
- Process CSV/XML data feeds
- Integrate with third-party services

Maintenance Operations
----------------------

- Bulk content updates
- Database cleanup
- Asset management
- Automated backups

..  _start-configuration-examples:

Configuration Examples
======================

CSV Import with Field Mapping
-----------------------------

..  code-block:: yaml

    import:
      tasks:
        productImport:
          source:
            component: source.csv@1
            config:
              file: "fileadmin/imports/products.csv"
              delimiter: ";"
          preProcessors:
            - component: processor.value-rules@1
              config:
                rules:
                  - {rule: copy, field: product_name, from: name}
                  - {rule: copy, field: product_price, from: price}
                  - {rule: copy, field: product_desc, from: description}
          target:
            component: DataTargetDB
            config:
              table: "tx_shop_domain_model_product"

XML Export with Validation
--------------------------

..  code-block:: yaml

    export:
      tasks:
        newsExport:
          source:
            component: DataSourceDB
            config:
              table: "tx_news_domain_model_news"
              where:
                hidden: 0
                deleted: 0
          converters:
            # converts each record into an XML element <item>
            - component: converter.xml-stream@1
              config:
                targetClass: "CPSIT\\ImportExportCore\\Domain\\Model\\DataStream"
                nodeName: "item"
          target:
            component: target.xml-stream@1
            config:
              output: file            # write to a temporary file
              rootNodeName: "news"
          finishers:
            # store the temporary file as fileadmin/exports/news.xml
            - component: finisher.write-file@1
              config:
                target:
                  name: "news.xml"
                  directory: "exports"
                  conflictMode: replace
            - component: finisher.validate-xml@1
              config:
                file: "fileadmin/exports/news.xml"
                schema:
                  file: "fileadmin/schemas/news.xsd"

..  _start-troubleshooting:

Troubleshooting
===============

Common Issues
-------------

1. **Memory Limits**: The records of a task (except queue sources) are read
   before they are processed; for large datasets, increase the PHP memory limit or split the data with a
   queue
2. **File Permissions**: Ensure TYPO3 can read source files and write to target
   locations
3. **Database Connections**: Verify database credentials for external sources
4. **Component Configuration**: Check component configuration syntax and
   required parameters

Log Files
---------

Check TYPO3 log files for detailed error information:

- ``var/log/typo3_*.log``
- Component-specific error messages
- The deprecation log for deprecated options

..  _start-api-documentation:

API Documentation
=================

For detailed API documentation, refer to the inline code documentation. The UML
diagrams in ``Documentation/UML/`` describe an earlier version and are not
updated for 4.0.

..  _start-contributing:

Contributing
============

Please refer to :ref:`Development guide <development>` for guidelines on:

- Setting up development environment
- Coding standards
- Testing procedures
- Contribution workflow

--------------

Support
=======

- **Issues**: Report bugs and feature requests on GitHub
- **Documentation**: This documentation covers all aspects of the extension
- **Community**: Join TYPO3 community channels for general support

For enterprise support and custom development, contact CPS IT GmbH.

..  toctree::
    :hidden:
    :titlesonly:

    INSTALL
    OVERVIEW
    CONFIGURATION
    YAML_CONFIGURATION
    COMPONENT
    Persistence
    Schemas
    Service/DatabaseConnectionService
    DEVELOPMENT
    Developer/Components
    CORE_MIGRATION
    DEPRECATIONS
