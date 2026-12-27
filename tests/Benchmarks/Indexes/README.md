# Pair 5 MySQL index benchmark

This experiment uses a disposable, socket-only MySQL instance. Run as an
unprivileged user with Python 3, MySQL client and server, PHP CLI and PDO
MySQL in PATH. It creates private temporary data under /tmp. No existing
server or application configuration is needed. The CLI check requires the
Pair checkout with Composer dependencies, or an installed Pair binary.

From this directory, choose a new output directory for each run.

```sh
here=$(pwd)
output=$(mktemp -d)
cd "$output"
python3 "$here/run.py" --binary "$here/../../../bin/pair"
```

Omit `--binary` to benchmark the migration alone. With a binary the script
uses a SELECT-only user, verifies the JSON and SQL plans against the
migration, applies it using the isolated server's administrator, checks
for a clean second pass, exercises rollback and checks the original plan.
In a standalone bundle the SQL template can sit next to `run.py`.

Use `--explore` in a separate run to add two experimental composite keys.
One targets recently registered passkeys and one targets recent log entries
by event. Both are excluded from the standard migration.

## Inputs and measurements

The fixture captures the starter's relevant columns, engines and keys on
nine tables. It omits foreign keys to isolate index costs. There are 100,000
mobile tokens, 10,000 users, 10,000 MEMORY sessions, 100 OAuth clients with
20,000 tokens, 20,000 grants, 40,000 passkeys, 20,000 remembered identities
and 20,000 log events. Both schemas start with identical rows. The migration
is applied only to the candidate. InnoDB tables are rebuilt and analyzed on
both sides before timing. The clock used in SQL is fixed to keep expiration
predicates and comparison results identical.

* `indexes.json` contains server versions, EXPLAIN key choices and row
  estimates, per-table data plus index bytes, and per-round microseconds.
* `indexes.csv` shows medians and changes in elapsed time. Negative is faster.
* Read metrics are means of ten PDO executions including row retrieval,
  over ten alternating timed rounds. Each round checks matching results.
  ACL projections and the recent-log filter represent selected access paths,
  not a complete controller request.
* Write metrics use twenty alternating rounds of single, committed
  statements affecting exactly 100 synthetic rows each. Each cycle removes
  its own test rows. They isolate database work and exclude HTTP, password
  hashing, PHP model hydration and the business logic of real token rotation.
* One extra warmup round is discarded in each phase. Repeated reads hit a
  warm database on a local socket. Repeat independent runs to assess noise.
  These numbers do not estimate the throughput of a deployed application.

## Observed workload

Run `python3 workload.py` from this directory after installing development
dependencies, or pass `--binary /absolute/path/to/vendor/bin/pair` to test
an installed package. The server must support Performance Schema. The
script starts an isolated MySQL instance, generates orders and invoice
traffic plus a LEFT JOIN on buyers and 20,000 purchases, and grants the
CLI fixture access to nine digest columns only in Performance Schema.
It checks missing access and empty input, scope, redaction, aggregation,
JSON, exit codes and the optional covering recommendation. It checks the
20-plan cap, a restricted projection, and that UPDATE and DELETE digests
never produce probes. The full and filtered JOIN plans must refer to the
right tables. The estimated key after migration must match the key chosen
by EXPLAIN on the actual fixture query.

The administrator adds only fixed fixture indexes. The script verifies
the plan, all returned rows, lower examined row counts, and that the CLI
stops suggesting the installed keys. It measures two sets of 100 queries per case
after warmup using differences in MySQL statement counters. The normalized
statistics include prior executions. Never reset shared server counters
to run this test.
