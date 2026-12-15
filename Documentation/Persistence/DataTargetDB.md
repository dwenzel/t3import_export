DataTargetDB
=============

Persists records in a database.

**Note!**
If a record has a field with the special key `__identity`, the record with
this `uid` is updated. Use `ignoreIdentity` to insert all records and
`allowedFields` to restrict the fields which are written, see
[Recommended options](#recommended-options).

## Configuration

## required

| property               | type   | default | description       |
| -----------------------|:------:|---------|-------------------|
| **class**              | string | none    | fully qualified class name, i.e. *
CPSIT\T3importExport\Persistence\DataTargetDB* |
| **config.table**       | string | none    | target table in database |

## optional

| property               | type   | default | description       |
| -----------------------|:------:|---------|-------------------|
| **
config.identifier**  | string | none    | Identifier of a database connection registered with the [DatabaseConnectionService](../Service/DatabaseConnectionService.md) |
| **config.unsetKeys**   | string | none    | A comma separated list of field names. If set any of this fields  |
| **config.skip**        | array  | none    | A condition describing when the record should **not** be persisted  |
| **config.allowedFields** | string or array | none | Comma separated list or array of field names which are written. Other fields of the records are not written; at the end of the task, a notice (1795400331) names them and the number of records, once for each table. `__identity` is kept, see `ignoreIdentity`. An empty list, a key without value (`null`) or an array with other values than field names makes the configuration invalid |
| **config.ignoreIdentity** | bool | `false` | Ignore the key `__identity` of the records: all records are inserted, no record is updated by its `uid`. At the end of the task, a notice (1795400332) names the number of records. A value which is not scalar makes the configuration invalid |

### Recommended options

By default, every key of a record is written as a column, and a record with
the key `__identity` updates the existing record with this `uid`. If the
records come from a file or another source which is not under your control,
restrict the target:

* `allowedFields`: list the fields that the import writes
* `ignoreIdentity: true`: if the import only creates records

```yaml
target:
  class: CPSIT\T3importExport\Persistence\DataTargetDB
  config:
    table: tt_content
    allowedFields: pid,CType,header,bodytext
    ignoreIdentity: true
```

## Examples

### Simple

Persist records into table _tt_content_ of TYPO3 DB

```
module.tx_t3importexport.settings.import.tasks.exampleTask {
  target {
    class = CPSIT\T3importExport\Persistence\DataTargetDB
    config {
      table = tt_content
    }
  }
}
```

### Extended

1. unset keys _foo_ and _bar_ of each record before persisting

```
module.tx_t3importexport.settings.import.tasks.exampleTask {
  target {
    class = CPSIT\T3importExport\Persistence\DataTargetDB
    config {
      table = tt_content
      unsetKeys = foo,bar
    }
  }
}
```

2. skip if field `foo` is not empty

```
module.tx_t3importexport.settings.import.tasks.exampleTask {
  target {
    class = CPSIT\T3importExport\Persistence\DataTargetDB
    config {
      table = tt_content
      skip.ifNotEmpty.field = foo
    }
  }
}
```

3. skip if field `foo` is empty

```
module.tx_t3importexport.settings.import.tasks.exampleTask {
  target {
    class = CPSIT\T3importExport\Persistence\DataTargetDB
    config {
      table = tt_content
      skip.ifEmpty.field = foo
    }
  }
}
```
