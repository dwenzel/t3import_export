DataTargetDB
=============

Persists records in a database.

**Note!**
If a record has a field with the special key `__identity`, the record with
this `uid` is updated, otherwise a new record is inserted. All other keys of
the record are written into the columns of the same name.

The keys and values of a record come from the imported data (e.g. a CSV or
XML file), unless they are removed or set by the configuration. Without the
options `allowedFields` and `ignoreIdentity`, the imported data can choose
the columns and, with `__identity`, the record which is updated. We
recommend:
- `allowedFields` with the columns the import writes,
- `ignoreIdentity = 1` if the import only inserts records. If it updates
  records, set `__identity` by the configuration (e.g. a lookup), not from a
  field of the imported data.

Protected tables (e.g. `be_users`) are refused, see
[Protected tables](../Persistence.md#protected-tables).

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
| **config.allowedFields** | string or array | none | Comma separated list (or array of strings) of the columns which are written. An empty list is not valid. Other keys of the record are not written; after the last record, one notice per table lists them with the number of records concerned. `__identity` is not affected (see `ignoreIdentity`). Without this option all keys are written. |
| **config.ignoreIdentity** | bool | 0     | If 1, the key `__identity` of the record is removed: the record is always inserted, no existing record is updated. |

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

4. write only the columns _pid_, _header_ and _bodytext_, insert only

```
module.tx_t3importexport.settings.import.tasks.exampleTask {
  target {
    class = CPSIT\T3importExport\Persistence\DataTargetDB
    config {
      table = tt_content
      allowedFields = pid,header,bodytext
      ignoreIdentity = 1
    }
  }
}
```
