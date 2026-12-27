# Static analysis and performance checks

Run these commands from a Pair framework checkout after `composer install`.
The tools use local fixtures and require no application, database or API keys.

## PHPStan

```sh
composer analyse
```

PHPStan checks all PHP files in `src/`, both benchmark scripts, the
[magic property checks](../tools/phpstan/properties.php), optional SDK contracts
and factory subclasses at level 5 with PHP 8.4.1 as the language target.
The [CRUD model fixture](../tests/Support/FakeCrudExposeableModel.php) also exercises
the `ApiExposable` trait during analysis without loading a consuming application.
CI runs the same command under PHP 8.4 and 8.5.
The locked development dependencies include PHPStan and the PSR-18
interfaces used by the optional Windows push adapter.

[Rules](../tools/phpstan/rules.neon) declare the types of constants provided
by application startup. PHPStan scans [declarations](../tools/phpstan/constants.php)
without executing the bootstrap. The [default configuration](../phpstan.neon.dist)
also loads a [baseline](../tools/phpstan/baseline.neon) of existing diagnostics.
Each entry records the source path, identifier, message pattern and occurrence
count. A new diagnostic fails the check. Removing a previously matched issue
can also fail it until the corresponding entry is reduced or deleted.

To review all findings, including the original debt, run the following command.
An exit status of 1 is expected while findings remain. Keep the output outside
the checkout.

```sh
composer analyse:full -- --error-format=json > /tmp/pair-analysis.json
```

Match each `@param` name to the signature and keep the tags in parameter order.
Declare magic properties on the class that exposes them. Check the accessors
and ORM bindings first. Use `@property-read` for computed values and `@property`
when reads and writes have the same type. If the setter converts the input,
pair `@property-read` with `@property-write` to describe the two types separately.
Keep optional audit columns on the models that actually declare them.
The row type in `Query<TRow>` lets PHPStan check properties after `first()`,
`firstOrFail()` or `firstWhere()`. Calling `setModel()` changes the type on the
current builder. A new call to the factory starts a separate query.

Run `composer analyse` after a change. PHPStan checks `assertType()` calls and
assignments from outside the classes without executing the file. Check optional
SDK dependencies before classifying a missing class as a framework error.

### Optional SDKs and inheritance

The [SDK configuration](../tools/phpstan/sdk.php) asks the registered Composer
loaders for each package's entry class. If the class cannot be located, PHPStan
scans a small [signature file](../tools/phpstan/sdk/) for just the API used by
Pair. Each installed package takes precedence independently. These declarations
are never executed or added to Composer autoloading. They are excluded from
the distribution. Keep them aligned with the adapter when adding methods.

The [integration checks](../tools/phpstan/integrations.php) exercise both
resolution paths. To validate against real packages without changing Pair's
dependencies, point PHPStan at a separate Composer autoloader containing only
the SDKs and their dependencies. Do not load an application bootstrap.

```sh
vendor/bin/phpstan analyse -c phpstan.neon.dist --memory-limit=1G \
    --autoload-file=/path/to/sdk-check/vendor/autoload.php
```

[Constructor contracts](../tools/phpstan/constructors.stub) apply only to this
analysis. Resource subclasses must accept a payload. Collection and Query
factories also construct subclasses without arguments. Keep additional
parameters optional and preserve the Query row template in the class stub.
PHPStan checks the [factory tests](../tests/Unit/Core/FactoryContractTest.php)
against these contracts. PHPUnit also runs them with actual subclasses.
Translator has a private constructor. PHPStan cannot enforce constructor
consistency for its subclasses, so its existing `new.static` finding remains
visible in the full report. The runtime test checks singleton dispatch.

### Maintaining the baseline

When fixing a reported issue, reduce its matching entry and rerun `composer analyse`.
For an intentional bulk cleanup, generate a separate candidate for review.

```sh
vendor/bin/phpstan analyse -c tools/phpstan/rules.neon src --memory-limit=1G \
    --generate-baseline=tools/phpstan/candidate.neon
git diff --no-index tools/phpstan/baseline.neon tools/phpstan/candidate.neon
```

Keep the benchmark scripts, SDK configuration and contract checks free of baseline entries.
Review any new finding before accepting a baseline change. CI never regenerates
the baseline.

## Repeatable measurements

```sh
XDEBUG_MODE=off composer benchmark
XDEBUG_MODE=off composer benchmark -- --json > /tmp/pair-before.json
# After changing the implementation, use the same host and PHP binary.
XDEBUG_MODE=off composer benchmark -- --compare=/tmp/pair-before.json
XDEBUG_MODE=off composer benchmark -- --compare=/tmp/pair-before.json --threshold=15
```

The timing loop uses `hrtime(true)`. One warm-up batch per scenario is discarded.
Each of 21 measured batches produces one average in microseconds per operation.
The median and nearest-rank p95 describe those batch averages. Throughput is
the reciprocal of the median in seconds. `peakBytes` is the largest increase
in PHP-managed memory over the start of a batch, measured after resetting
the peak counter. It excludes fixtures allocated before the batch and does
not measure process RSS or cumulative allocations.

| Scenario | Operation per iteration |
| --- | --- |
| `bootstrap_minimal_v4_input` | Build one immutable POST input with query, body and header fields. |
| `record_payload_v3_to_array` | Export the three scalar fields of a seeded record directly. |
| `record_payload_v4_read_model` | Map the same record into a typed read model and export it. |
| `json_endpoint_v4_prepare` | Map, encode and prepare a JSON response without sending it. |
| `server_rendered_v4_page` | Render a small PHP layout through `PageResponse` and discard the output. |
| `orm_hydrate_row` | Hydrate an ActiveRecord from a three-column object with fixed bindings. |
| `orm_compile_select` | Build a filtered, ordered, limited SELECT and extract SQL and bindings. |
| `collection_filter_100` | Filter 100 in-memory orders and project 50 IDs. |
| `adapter_lookup` | Resolve a previously constructed, type-checked adapter. |

The historical `composer run benchmark-v4` command retains its five-scenario,
single-pass text format. Its labels refer to programming patterns in this
checkout. Neither mode launches another Pair version. SQL compilation excludes
database round trips, and rendering includes local template file access.

### Comparing reports

`--json` writes one JSON document to standard output. `--compare=FILE` reads a
local JSON reference up to 1 MiB. A positive change means more time per operation.
Use `--threshold=PERCENT` to set a maximum increase in the median for any scenario.
The example uses 15 percent. Without this option, comparisons are informational.

| Exit status | Meaning |
| --- | --- |
| 0 | Report written and any requested threshold met. |
| 1 | Invalid arguments, invalid or incompatible reference, or failed workload. |
| 2 | One or more median increases exceeded the requested threshold. |

Reports include the measurement protocol version, PHP version, OS family,
architecture, OPcache, JIT, active Xdebug modes, sample count and iterations.
Use the same hardware, PHP configuration and workload for both runs. Recheck
unexpected changes on an idle host. A matching environment record alone cannot
account for CPU model, power settings or other processes. Increment
`BenchmarkRunner::VERSION` when the workload or measurement protocol changes.

`--quick` runs three short batches of 100 iterations for testing the command.
Its results cannot be compared with regular runs. CI saves a full JSON report
for each PHP version for 30 days. Pull requests also run the base commit
on the same runner. A regression above 25% triggers one repeat. A second
failed comparison fails the job. Inspect both reports and reproduce the
result on idle hardware. These CLI scenarios do not measure HTTP latency.
