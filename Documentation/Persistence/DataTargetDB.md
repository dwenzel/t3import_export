DataTargetDB
=============

Persists records in a database.

**Note!**
If a record has a field with the special key `__identity`, the record with
this `uid` is updated. Otherwise a new record is inserted. All other keys of
a record are written as fields of the table.

**Recommendation:** if the records come from data which is not fully trusted
(e.g. files or feeds of other systems), set `config.allowedFields` to the
fields which the task should write, and `config.ignoreIdentity = 1` if the
task should only insert records. Otherwise the data can update any record of
the table and write any field of it (e.g. `pid`, `hidden` or `uid`).

Protected tables (e.g. `be_users`) are refused, see
[Protected tables](../CONFIGURATION.md#protected-tables).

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
| **config.allowedFields** | string or array | none  | A comma separated list (or an array) of field names. An empty or invalid list makes the configuration invalid. If set, only these fields are persisted; other fields of a record are removed and reported in one notice per task (message ID 1795400501). The key `__identity` is not affected, see `ignoreIdentity`. |
| **config.ignoreIdentity** | bool  | 0       | If 1, the key `__identity` is removed from each record, so that records are always inserted and never update existing records |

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

4. insert records with the fields `header`, `bodytext` and `pid` only

```
module.tx_t3importexport.settings.import.tasks.exampleTask {
  target {
    class = CPSIT\T3importExport\Persistence\DataTargetDB
    config {
      table = tt_content
      allowedFields = header,bodytext,pid
      ignoreIdentity = 1
    }
  }
}
```
