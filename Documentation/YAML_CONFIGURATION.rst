..  _yaml-configuration:

========================
YAML Configuration Guide
========================

This guide provides comprehensive information about using YAML configuration
files with the Import & Export extension.

Overview
========

YAML is the only configuration format for tasks and sets since version 4.0. It
offers:

- **Better Readability**: Clear hierarchical structure
- **Easier Maintenance**: Version control friendly
- **Environment Management**: Easy environment-specific configurations

Tasks and sets from YAML files in the configured directories
(``$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories']``)
are available on the command line and in the backend modules (Import, Export).
Tasks and sets in TypoScript (``module.tx_t3importexport.settings``) are not
read any more since version 4.0; convert them with
``t3import-export:convert-typoscript``, see
:ref:`Deprecations <deprecations-typoscript-configuration>`.

..  _yaml-configuration-configuring-the-directories:

Configuring the directories
---------------------------

Set the directories in the system configuration, e.g. in
``config/system/additional.php``:

..  code-block:: php

    $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = [
        'EXT:my_sitepackage/Configuration/ImportExport',
    ];

..  warning::

    Every YAML file in these directories becomes task configuration, and tasks
    can write to any table without the DataHandler. The directories must not be
    writable by backend users or by the web server: no directory in
    ``fileadmin/`` or another file storage (FAL), no upload directory. Use a
    directory of a site package or extension under version control, or one
    below ``config/`` of the project, e.g. ``config/import-export/``. The same
    applies to files loaded with ``--yaml-config``, which must be inside these
    directories.

- The configured list replaces the default
  (``EXT:t3import_export/Configuration/ImportExport``).
- All ``*.yaml`` files in each directory are loaded while the extension boots
  (``ext_localconf.php`` of t3import_export). Directories added later, e.g. in
  the ``ext_localconf.php`` of an extension that depends on t3import_export and
  is therefore loaded after it, are not read.
- The files of a directory are loaded in alphabetical order; subdirectories and
  ``*.yml`` files are not read. A later file is merged into the configuration of
  the earlier ones.

YAML Structure Reference
========================

Complete Configuration Schema
-----------------------------

..  code-block:: yaml

    import:
      tasks:
        taskIdentifier:
          label: "Human-readable task name"
          description: "Detailed task description"

          # Optional: Initialize before processing
          initializers:
            - component: "initializer identifier or class name"
              config:
                # initializer-specific configuration

          # Required: Data source
          source:
            component: "source identifier or class name"
            config:
              # source-specific configuration

          # Optional: Transform data before conversion
          preProcessors:
            - component: "pre-processor identifier or class name"
              config:
                # preprocessor-specific configuration

          # Optional: Convert data format
          converters:
            - component: "converter identifier or class name"
              config:
                # converter-specific configuration

          # Required: Data target
          target:
            component: "target identifier or class name"
            config:
              # target-specific configuration

          # Optional: Enhance objects after conversion
          postProcessors:
            - component: "post-processor identifier or class name"
              config:
                # postprocessor-specific configuration

          # Optional: Finalize after processing
          finishers:
            - component: "finisher identifier or class name"
              config:
                # finisher-specific configuration

      sets:
        setIdentifier:
          label: "Human-readable set name"
          description: "Detailed set description"
          tasks: "task1,task2,task3"

    export:
      # Same structure as import
      tasks: {}
      sets: {}

Data Sources Configuration
==========================

CSV Data Source
---------------

..  code-block:: yaml

    source:
      component: source.csv@1
      config:
        file: "fileadmin/imports/data.csv"          # Required: File path
        delimiter: ","                              # Optional: Field delimiter (default: ,)
        enclosure: "\""                             # Optional: Field enclosure (default: ")
        escape: "\\"                                # Optional: Escape character (default: \)
        header: true                                # Optional: First row holds the field names (default: true without fields)
        encoding: "UTF-8"                           # Optional: File encoding (default: UTF-8)

XML Data Source
---------------

..  code-block:: yaml

    source:
      component: source.xml@1
      config:
        file: "fileadmin/imports/data.xml"          # Required: File path (or url)
        element: "record"                           # Name of the record elements (or expression)
        # expression: "//data/record"               # XPath expression for the record elements
        namespaces:                                 # Optional: XML namespaces
          ns1: "http://example.com/namespace1"
          ns2: "http://example.com/namespace2"
        lists: ["category"]                         # Optional: child elements that are always lists

See :ref:`DataSourceXML <persistence-datasourcexml>`.

Database Data Source
--------------------

..  code-block:: yaml

    source:
      component: DataSourceDB
      config:
        table: "source_table"                       # Required: Source table name
        fields: ["uid", "title"]                    # Optional: fields, default all
        where:                                      # Optional: field => value
          hidden: 0
          deleted: 0
        orderBy:                                    # Optional: field => ASC/DESC
          sorting: ASC
          title: ASC
        limit: 1000                                 # Optional: maximum number of records
        connection: "Default"                       # Optional: connection, default: table mapping

The options of earlier versions (``where`` as SQL string, ``join``, ``groupBy``)
are still read, but deprecated; see
:ref:`DataSourceDB <persistence-datasourcedb>`.

Repository Data Source
----------------------

..  code-block:: yaml

    source:
      component: source.extbase-repository@1
      config:
        class: "Vendor\\Extension\\Domain\\Model\\Item"  # Required: domain model; its repository is used
        storagePids: "12,13"                        # Optional: storage pages
        languageId: 1                               # Optional: language
        limit: 100                                  # Optional: maximum number of records
        offset: 0                                   # Optional

The records are arrays of the properties of the domain objects.

Data Targets Configuration
==========================

Database Data Target
--------------------

..  code-block:: yaml

    target:
      component: DataTargetDB
      config:
        table: "target_table"                       # Required: Target table name
        unsetKeys: "foo,bar"                        # Optional: Fields removed before writing
        connection: "Default"                       # Optional: Database connection name (default: table mapping)
        key: ["import_id"]                          # Optional: Fields that identify a row to update

A record with ``__identity`` updates the row with this ``uid``. Fields such as
``pid`` must be set in the record. See
:ref:`DataTargetDB <persistence-datatargetdb>`.

CSV Data Target
---------------

..  code-block:: yaml

    target:
      component: target.csv@1
      config:
        file: "fileadmin/exports/data.csv"          # Required: Output file path, replaced if it exists
        fields: "uid,title"                         # Optional: fields to write (default: fields of the first record)
        delimiter: ","                              # Optional: Field delimiter
        enclosure: "\""                             # Optional: Field enclosure
        header: true                                # Optional: Write the field names (default: true)
        bom: false                                  # Optional: UTF-8 byte order mark (default: false)

See :ref:`DataTargetCSV <persistence-datatargetcsv>`.

XML Stream Data Target
----------------------

..  code-block:: yaml

    target:
      component: target.xml-stream@1
      config:
        output: "file"                              # write to a temporary file (default: the output)
        rootNodeName: "data"                        # Optional: Root element name (default: rows)
        rootAttributes:                             # Optional: Attributes of the root element
          version: "1.0"
        header: '<?xml version="1.0" encoding="UTF-8"?>'  # Optional: first line
        # template: "EXT:my_extension/Resources/Private/Export/feed.xml"  # Optional: template with {{CONTENT}}
        # templateReplace:                         # Optional: replaces {{key}} in the template
        #   date: NOW                               # NOW: the current time (DATE_W3C)

The records must be converted to XML first, e.g. with the converter
``ArrayToXMLStream``. The finisher ``WriteFile`` stores the temporary file in a
storage, ``DownloadFileStream`` sends it to the browser.

Without ``output: "file"``, the XML is written to the standard output on the
command line. Outside of the command line, e.g. in the backend modules or when a
task is run from the scheduler module, the XML is written into a temporary file
as with ``output: "file"``, and nothing is written into the response. Add the
finisher ``DownloadFileStream`` to send the file to the browser.

Component Configuration Examples
================================

The examples reference components by their identifiers with ``component``, e.g.
``component: processor.set-values@1``. A class name can be used instead, and
``class`` is a synonym of ``component``. The TYPO3 database adapters
``DataSourceDB`` and ``DataTargetDB`` and the queue adapters ``DataSourceQueue``
and ``DataTargetQueue`` have no identifier; they are referenced by these short
names (e.g. ``component: DataSourceDB``) or by class name. Deprecated classes
have neither and are referenced by class name. See
:ref:`Components <component-identifiers>`; the command
``t3import-export:components`` lists the registered identifiers.

Initializers
------------

Truncate Tables
~~~~~~~~~~~~~~~

..  code-block:: yaml

    initializers:
      - component: initializer.truncate-tables@1
        config:
          tables: "table1,table2"                   # Comma-separated table names

Delete from Table
~~~~~~~~~~~~~~~~~

..  code-block:: yaml

    initializers:
      - component: initializer.delete-from-table@1
        config:
          table: "target_table"
          where: "pid = 123 AND sys_language_uid = 0" # SQL, used as it is

PreProcessors
-------------

Copy, Rename and Map Values
~~~~~~~~~~~~~~~~~~~~~~~~~~~

Pre-processors of ``cpsit/import-export-core``, see
:ref:`Deprecations <deprecations-deprecated-in-32>` for the replacements of the
pre-processors removed in 4.0.

..  code-block:: yaml

    preProcessors:
      - component: processor.value-rules@1
        config:
          rules:
            - {rule: copy, field: new_title, from: source_title}
            - {rule: rename, field: new_field_name, from: old_field_name}
            - {rule: map, field: hidden, values: {active: 0, inactive: 1}, otherwise: 1}
            - {rule: remove, fields: [internal_note]}

Database Lookup
~~~~~~~~~~~~~~~

..  code-block:: yaml

    preProcessors:
      - component: processor.lookup@1
        config:
          table: "sys_category"                     # Lookup table
          connection: "Default"                     # TYPO3 connection (the table mapping is not read)
          match:
            title: "category_name"                  # Column title = value of the record field category_name
          values:
            deleted: 0                              # No restrictions apply implicitly
          columns:
            - {column: uid, field: category_uid}    # Record field for the column uid
          onMissing: remove                         # Remove category_uid if nothing is found

``processor.lookup@1`` is the lookup of ``cpsit/import-export-core``, see
`LookupPreProcessor <https://cps-it.github.io/import-export-core/Configuration/Components/PreProcessors/LookupPreProcessor.html>`__
for lists of rows (``multiple``), ``in`` with ``keepOrder``, further operators
and ``filter``. The pre-processor ``LookUpDB`` (``processor.lookup-db@1``) of
the extension is deprecated, see
:ref:`Migration to the core lookup <components-preprocessors-look-up-db-core-lookup>`.

String to Time Conversion
~~~~~~~~~~~~~~~~~~~~~~~~~

..  code-block:: yaml

    preProcessors:
      - component: processor.string-to-time@1
        config:
          fields: "publish_date,update_date"        # Comma-separated field names, parsed with strtotime()
          multipleRowFields: "dates"                # Optional: fields with a list of child rows

Set Field Values
~~~~~~~~~~~~~~~~

..  code-block:: yaml

    preProcessors:
      - component: processor.set-values@1
        config:
          values:                                   # existing values are replaced
            pid: 123

PostProcessors
--------------

Generate File Reference
~~~~~~~~~~~~~~~~~~~~~~~

..  code-block:: yaml

    postProcessors:
      - component: post-processor.file-reference@1
        config:
          sourceField: "image_id"                   # Field with the uid of the file (sys_file)
          targetField: "image"                      # Field for the file reference
          targetPage: 42                            # Optional: page of the reference record

See
:ref:`GenerateFileReference <components-postprocessors-generatefilereferenc>`
for array records.

Set Localization Parent
~~~~~~~~~~~~~~~~~~~~~~~

The post-processor ``SetL10nParent`` (``post-processor.l10n-parent@1``) is
deprecated. Look up the parent with the pre-processor ``processor.lookup@1``
of the core, see
:ref:`Migration to the core lookup <components-postprocessors-setl10nparent-migration>`:

..  code-block:: yaml

    preProcessors:
      - component: processor.lookup@1
        config:
          table: "tx_myext_record"                  # Table of the localization parent
          connection: "Default"
          match:
            import_id: "l10n_parent"                # Column import_id = value of the field l10n_parent
          values:                                   # Restrictions are written explicitly
            deleted: 0
            hidden: 0
          filter:
            all:
              - {field: starttime, op: '<=', value: {date: P0D}}
              - any:
                  - {field: endtime, op: '=', value: 0}
                  - {field: endtime, op: '>', value: {date: P0D}}
          columns:
            - {column: uid, field: l10n_parent}     # The uid of the parent replaces the value

Recreate Slug
~~~~~~~~~~~~~

..  code-block:: yaml

    postProcessors:
      - component: post-processor.recreate-slug@1
        config:
          tableName: "tx_news_domain_model_news"    # Optional: table (default: pages)
          slugField: "path_segment"                 # Optional: slug field (default: slug)

The slug is generated from the fields set in the TCA of the slug field.

Finishers
---------

Clear Cache
~~~~~~~~~~~

..  code-block:: yaml

    finishers:
      - component: finisher.clear-cache@1
        config:
          pages: "1,3,5"                            # Comma-separated page IDs
          # all: 1                                  # or clear the caches of all pages

Validate XML
~~~~~~~~~~~~

..  code-block:: yaml

    finishers:
      - component: finisher.validate-xml@1
        config:
          file: "fileadmin/exports/data.xml"        # File to validate (or url)
          schema:
            file: "fileadmin/schemas/data.xsd"      # Optional: XSD schema file (or url)

Move File
~~~~~~~~~

..  code-block:: yaml

    finishers:
      - component: finisher.move-file@1
        config:
          source:
            name: "data.csv"                        # File in the storage
            directory: "temp"                       # Optional
            storage: 1                              # Optional (default: 1)
          target:
            name: "data-processed.csv"
            directory: "archive"                    # Optional, created if missing
            conflictMode: overrideExistingFile      # Optional: cancel, renameNewFile (default), overrideExistingFile

Advanced Configuration Patterns
===============================

Multi-Environment Setup
-----------------------

Files are merged in the order they are loaded: maps are merged, lists and scalar
values of the later file replace those of the earlier one. With
``--yaml-config`` the given file is merged over the configuration loaded from
the directories.

Base Configuration (base.yaml)
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

..  code-block:: yaml

    import:
      tasks:
        baseTask:
          label: "Base Import Task"
          source:
            component: source.csv@1
            config:
              delimiter: ","
              enclosure: "\""
          target:
            component: DataTargetDB

Development Override (development.yaml)
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

..  code-block:: yaml

    import:
      tasks:
        baseTask:
          source:
            config:
              file: "fileadmin/dev/test-data.csv"
          target:
            config:
              table: "dev_target_table"

Production Override (production.yaml)
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

..  code-block:: yaml

    import:
      tasks:
        baseTask:
          source:
            config:
              # absolute path in an allowed directory (default: var/import/)
              file: "/var/www/html/var/import/production-data.csv"
          target:
            config:
              table: "target_table"
          initializers:
            - component: initializer.truncate-tables@1
              config:
                tables: "target_table"

Complex Data Transformation Pipeline
------------------------------------

..  code-block:: yaml

    import:
      tasks:
        complexTransform:
          label: "Complex Data Transformation"
          description: "Multi-step data transformation with validation and cleanup"

          # Clear target before import
          initializers:
            - component: initializer.truncate-tables@1
              config:
                tables: "target_table"

          source:
            component: source.csv@1
            config:
              file: "fileadmin/imports/complex-data.csv"

          preProcessors:
            # Step 1: Trim values
            10:
              component: processor.value-rules@1
              config:
                rules:
                  - {rule: trim, field: name}
                  - {rule: trim, field: desc}

            # Step 2: Map field names
            20:
              component: processor.value-rules@1
              config:
                rules:
                  - {rule: rename, field: title, from: name}
                  - {rule: rename, field: description, from: desc}
                  - {rule: rename, field: category_name, from: cat}

            # Step 3: Convert dates with strtotime()
            30:
              component: processor.string-to-time@1
              config:
                fields: "publish_date"

            # Step 4: Lookup categories
            40:
              component: processor.lookup@1
              config:
                table: "sys_category"
                connection: "Default"
                match:
                  title: "category_name"
                values:
                  deleted: 0
                columns:
                  - {column: uid, field: category_uid}
                onMissing: remove

            # Step 5: Set default values and remove fields
            50:
              component: processor.set-values@1
              config:
                values:
                  pid: 123
            60:
              component: processor.value-rules@1
              config:
                rules:
                  - {rule: remove, fields: [category_name]}

          target:
            component: DataTargetDB
            config:
              table: "tx_news_domain_model_news"

          postProcessors:
            # Generate URL slugs
            10:
              component: post-processor.recreate-slug@1
              config:
                tableName: "tx_news_domain_model_news"
                slugField: "path_segment"

          finishers:
            # Clear the caches of the news pages
            10:
              component: finisher.clear-cache@1
              config:
                pages: "123"

Configuration Validation
========================

The options of the components are described by JSON schemas; the command
``t3import-export:config:validate`` checks the tasks against them and reports
unknown options, which most components ignore, see :ref:`Schemas <schemas>`.
When a task is created, the following cases throw an
``InvalidConfigurationException``:

..  code-block:: yaml

    # Invalid: Missing required fields
    import:
      tasks:
        invalidTask:
          label: "Invalid Task"
          # ERROR: Missing 'source' and 'target'

    # Invalid: Unknown identifier or class name
    import:
      tasks:
        invalidTask:
          source:
            component: "source.unknown@1"          # ERROR: not registered; the message lists the identifiers of the role
          target:
            component: "NonExistentClass"          # ERROR: Class doesn't exist

    # Invalid: Malformed configuration of a component
    import:
      tasks:
        invalidTask:
          source:
            component: DataSourceDB
            config:
              table: ""                             # ERROR: Empty table name

A set that refers to an undefined task throws an
``InvalidConfigurationException`` as well.

Best Practices
==============

1. File Organization
--------------------

..  code-block:: text

    Configuration/ImportExport/
    ├── 10-import-tasks.yaml       # Import tasks
    ├── 20-export-tasks.yaml       # Export tasks
    └── 30-sets.yaml               # Sets

Files are loaded in alphabetical order; subdirectories are not read. Use a
separate configured directory for environment-specific files, e.g. one that is
added in ``config/system/additional.php`` only on production.

2. Configuration Naming
-----------------------

..  code-block:: yaml

    # Good: Descriptive task names
    import:
      tasks:
        importNewsFromExternalAPI:
          label: "Import News from External API"

        migrateUserDataFromLegacySystem:
          label: "Migrate User Data from Legacy System"

    # Bad: Generic names
    import:
      tasks:
        task1:
          label: "Import"

        import2:
          label: "Another Import"

3. Documentation and Comments
-----------------------------

..  code-block:: yaml

    import:
      tasks:
        complexImport:
          label: "Complex Data Import"
          description: |
            This task imports data from the external CRM system.

            Processing steps:
            1. Clean and validate incoming data
            2. Map legacy field names to new schema
            3. Resolve category references via database lookup
            4. Generate file references for images
            5. Clear relevant caches

            Data source: CRM export via SFTP
            Schedule: Daily at 2:00 AM
            Dependencies: Categories must be imported first

          # Clear target table to ensure clean state
          initializers:
            - component: initializer.truncate-tables@1
              config:
                tables: "crm_contacts"

4. Error Handling
-----------------

..  code-block:: yaml

    import:
      tasks:
        robustImport:
          label: "Import with skipped rows"

          source:
            component: source.csv@1
            config:
              file: "fileadmin/imports/data.csv"
              # false (default): rows with a wrong number of values are skipped
              # and reported; true: such a row ends the task
              strict: false

          target:
            component: DataTargetDB
            config:
              table: "tx_myext_record"
              # do not write records without title
              skip:
                ifEmpty:
                  field: title

Skipped rows and other problems are added as messages to the task result; later
components can be disabled by their IDs, see
:ref:`Components <component-by-message>`.

Command Line Usage
==================

Execute with YAML Configuration
-------------------------------

..  code-block:: bash

    # Execute specific export task from YAML file
    vendor/bin/typo3 t3import-export:export-task taskName --yaml-config config.yaml

    # Execute set from YAML file
    vendor/bin/typo3 t3import-export:import-set setName --yaml-config config.yaml

    # Use environment-specific configuration
    vendor/bin/typo3 t3import-export:import-set fullImport --yaml-config config/production.yaml
