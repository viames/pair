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
CLI fixture access to nine digest columns in Performance Schema.
It checks missing access and empty input, scope, redaction, aggregation,
JSON, exit codes and the optional covering recommendation. It checks the
20-plan cap, a restricted projection, and that UPDATE and DELETE digests
never produce probes. The full and filtered JOIN plans must refer to the
right tables. The estimated key after migration must match the key chosen
by EXPLAIN on the actual fixture query.

The script then grants the optional `SUM_ROWS_AFFECTED` column. It runs
20 reads on 5,000 quotes, 25 batches that change an unrelated note and
25 batches that change the projected amount. The second update phase must
expose 2,500 more rows to maintenance for the wider key. The `traffic`
snapshots show how the priority and comparison change at each step.

The administrator adds only fixed fixture indexes. The script verifies
the plan, all returned rows, lower examined row counts, and that the CLI
stops suggesting the installed keys. It measures two sets of 100 queries per case
after warmup using differences in MySQL statement counters. The normalized
statistics include prior executions. Never reset shared server counters
to run this test.

## Archive pagination and correlated filters

Run `python3 -B archive.py --binary /path/to/vendor/bin/pair > archive.json`
from this directory. The script starts a socket-only server, builds a
small InnoDB archive and runs 12 query shapes 20 times each. The fixture
has no original articles, timestamps or topic names. Its optional
`--profile file.json` accepts the article count and topic frequencies
as positive integers. For example, use the following shape.

```json
{"articles":2000,"categories":[800,500,300,200],"tags":[1000,400,100,20,10,1]}
```

Pass `--reference /path/to/earlier/vendor/bin/pair` to measure another
workload CLI against the same counters. Compare `matched` and `observed`
and inspect `current.coverage`. Eleven statements should produce plans,
including one `UNION ALL` with two lookups on the same table. The count
with only exclusions has no useful lookup.
The test checks the child table filter separately and rejects any DDL
or sample values in the report.

The fixture administrator hides and restores the date index. Six statement
shapes then share one potential key and the CLI flags the invisible index.
The script compares the exact page returned by 100 queries in each state.
`without` and `with` report the actual optimizer keys, total examined rows
and server mean latency in microseconds. The optimizer can choose the same
plan in both cases. This tests diagnosis, with equal frequencies chosen for
coverage. It does not estimate end-user traffic or production latency.

## Adjacent traffic intervals

Run `python3 -B windows.py --binary /path/to/vendor/bin/pair > windows.json`
from this directory. The private fixture creates a SELECT-only diagnostic
account. It first exercises missing grants, an empty boundary, file privacy,
overwrite refusal and changes to affected-row visibility. A three-arm union
reuses the same key twice. Its 30 calls in the first interval and six in the
second must each appear only once per key and plan. The first interval has
33 reads and four writes, the second has nine reads and 18 writes. One read
in the second period is outside the table filter. A final idle interval must
pass `--check` even when the previous period had suggestions.

`experiment` runs 1,000 identical page reads and 100 committed updates in
each of two adjacent intervals. The fixture administrator adds the suggested
index between them. The script compares the exact result rows, verifies the
chosen key with EXPLAIN and checks that examined rows fall. Compare
`before.interval` and `after.interval` for mean server times. The wall clock
also includes CLI and setup time, so rates here are for testing normalization.
Only the fixture administrator resets counters at the end to verify that the
CLI rejects discontinuous intervals. Never reset shared counters.

## Application reads and write costs

Run this experiment from a new output directory. It uses the same private
server as the other benchmarks and requires Performance Schema. Specify an
installed binary to measure the CLI shipped with the API edition.

```sh
here=$(pwd)
output=$(mktemp -d)
cd "$output"
python3 "$here/application.py" --binary /absolute/path/to/vendor/bin/pair
```

Omit `--binary` in a framework checkout with development dependencies.
Repeat in fresh directories for independent runs. No external server or
application is required. The account used by the CLI has SELECT only.

### Inputs and invariants

`application.sql` extends the starter fixture in `schema.sql`. Each database
has 120,000 orders across 101 tenants, 120,000 payments linked by a foreign
key to 20,001 buyers, 60,000 log events, 40,000 passkeys, 10,000 users and
20,000 mobile tokens. One tenant has 40% of orders. One buyer has 6,000
payments. The others have five or six. The order timeline, buyer lookup,
event name, passkey and token indexes already exist.

The script sends the same queries to two identical databases, then runs
`db:indexes --workload --explain --check --json`. It checks four suggestions,
including the two experimental keys in `candidates.sql`. It also checks that
the Bearer lookup stays covered. Only the fixture administrator applies
fixed DDL in the candidate schema. The CLI must then report no missing
keys there and the same four on the baseline. This is a joint comparison.
Each target table has one added key. The regular Pair migration is unchanged.

The fixture refreshes table statistics before discovery. Compare each
`before.suggestions[].size.estimatedBytes` with `indexBytes`, measured from
InnoDB pages after adding the keys. The estimates use the row counts
visible to the CLI. They can differ from actual allocations. The test
checks that the small active passkey lookup gets low priority.
After timing, the administrator grants access to `SUM_ROWS_AFFECTED` and
`traffic` records the updated baseline advice. These cumulative counters
include initial imports and warmups. The ingestion profile must trigger a
write warning for `log_events`. Concurrent counters can lose observations.

### Reading the results

`application.json` contains raw samples, per-index page sizes in bytes,
CLI evidence, EXPLAIN plans with representative fixture values, and table
checksums. `application.csv` summarizes the following metrics. Positive time
deltas represent extra cost. Positive throughput deltas represent gains.

* `us` measures per-query PDO latency including fetching all rows. Ten
  cohorts include common and rare statuses, small and large accounts, and
  the SQL shapes of Pair's active passkey and Bearer lookups. Each cohort
  has 12 paired blocks of 10 reads after warmup. The order alternates.
  The test compares every result, including denied access for revoked tokens.
  `examined` is the median of per-block mean rows examined from isolated
  Performance Schema counter differences.
* `single` measures 200 committed single-row statements per operation.
  `writes` measures 32 committed batches per operation in microseconds per
  100 rows. Each cycle inserts fresh rows, changes an indexed value, changes
  an unrelated value and deletes those rows. The update filters use the
  primary key. Row counts and restored data are checked. Batch inserts
  select 100 deterministic source rows. Each phase discards a warmup cycle.
* `mixes` runs four simultaneous PHP processes with a start barrier and
  non-overlapping write IDs. Six measured passes follow one warmup per
  profile. Each pass has 2,000 SQL operations. `browse` has 90% reads,
  5% order changes and 5% log inserts. `ingest` has 20% reads, 20% order
  changes and 60% log inserts. The second profile continues from the first.
  The summaries show median aggregate SQL operations per second, median
  per-pass read and write p95 in microseconds and median `logRows` from a
  separate lookup after each pass. New log rows use a different event name
  from the lookup. Both databases must end with identical data.

Timings include local database costs, with binary logging disabled. They
exclude HTTP, password hashing, PHP model hydration and application logic.
The distributions are synthetic. Compare several independent runs and
evaluate real parameter frequencies before choosing application indexes.

### Optional covering experiment

Use the same command with `--covering` in another empty directory. This
separate comparison measures only the three order cohorts and writes on
`orders`. Here `baseline` already has `(tenant_id,status,created_at)` and
`candidate` has `(tenant_id,status,created_at,cents)` instead. The original
`timeline` key remains in both schemas. The CLI must detect the covering
opportunity in the baseline and stop suggesting it in the candidate.
`updateAmount` changes the projected amount on its own. Compare its
additional cost with the benefit of avoiding clustered row reads.
The final `traffic` comparison checks 234 extra updates affecting 3,501
rows, including the two warmup cycles. `control` already has the shorter key,
so adding the wider key there would require its entire estimated allocation.
There is no concurrent phase in this comparison.
