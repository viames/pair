# Pair 5 HTTP benchmark

[Apple M4 alpha.2](#pair-500-alpha2-benchmarks-on-apple-m4) ·
[Apple M4 development build](#http-requests-per-second-with-16-clients) ·
[p99 latency](tail.md) ·
[Prepared configuration](startup.md) ·
[Profile and orders](profiles.md) ·
[Authenticated reads](#authenticated-reads-on-linux) ·
[Linux alpha.2](#linux-http-results-for-alpha2) ·
[Development run method](#how-we-measured) ·
[Reproduce the snapshot](#reproduce-the-comparison)

## Pair 5.0.0-alpha.2 benchmarks on Apple M4

[Compare all six scenarios](https://viames.github.io/pair/docs/benchmarks/pair-5/) ·
[Methodology, confirmation runs and CSV data](https://viames.github.io/pair/docs/benchmarks/pair-5/alpha2-m4/)

The table shows median HTTP requests per second across five starts in the main
series. The local test used Apple M4, PHP 8.5.12, four PHP-FPM workers and 16
concurrent clients. Both Pair editions use the published `5.0.0-alpha.2` packages.
Bold indicates the highest median in each column.

| Framework | Public JSON | Escaped HTML | 20 public rows | API key | Bearer profile | Bearer + 20 orders |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Pair 5 | 21,471 | **25,832** | 6,278 | **12,909** | **12,725** | 3,611 |
| Pair 5 API | **22,954** | 25,264 | **6,416** | 11,761 | 12,681 | **3,742** |
| Slim 4.16.3 | 20,425 | 22,988 | 5,443 | 12,294 | 12,442 | 3,593 |
| CakePHP 5.4.6 | 13,404 | 15,417 | 5,771 | 9,053 | 9,580 | 3,278 |
| Symfony 8.2.2 | 11,356 | 14,305 | 5,626 | 9,016 | 9,100 | 3,261 |
| CodeIgniter 4.7.7 | 8,389 | 10,713 | 5,071 | 7,042 | 6,890 | 2,996 |
| Laravel 13.49.0 | 4,806 | 5,456 | 3,570 | 4,462 | 4,411 | 2,248 |

Across both series and all six scenarios, the runner verified 1,920,368
responses for HTTP status, media type and expected body. The
[tagged-release reproduction steps](https://viames.github.io/pair/docs/benchmarks/pair-5/alpha2-m4/#reproduce)
include the workload patches for the original kit.

## HTTP requests per second with 16 clients

Apple M4 · Development build `1e92f7f` · Median across five independent starts per workload.

The full development build served **25,046 public JSON requests per second**
in a separate 60-second run that checked all 1,502,810 responses. The median
latency was **0.627 ms** and the p95 was **0.760 ms**. Explore the
[development build comparison](https://viames.github.io/pair/docs/benchmarks/pair-5/?mode=http).

![Public JSON throughput for seven frameworks at 16 clients. Both Pair 5 editions lead. Exact rates are in the JSON column below.](http-json-throughput.webp)

Bold marks the highest rate in each column.

| Framework | JSON | HTML | 20 public rows | API key | Bearer profile | Bearer + 20 orders |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Pair 5 preview | 26,322 | 26,250 | 6,544 | 13,569 | 12,981 | **6,263** |
| Pair 5 API preview | **26,453** | **26,316** | **6,596** | **13,584** | **13,004** | 6,210 |
| Slim 4.16.3 | 23,314 | 23,385 | 6,568 | 12,631 | 12,589 | 6,184 |
| CakePHP 5.4.6 | 15,398 | 15,350 | 5,900 | 9,791 | 9,883 | 5,672 |
| Symfony 8.2.2 | 14,873 | 14,531 | 6,022 | 9,513 | 9,550 | 5,618 |
| CodeIgniter 4.7.7 | 10,714 | 11,051 | 5,258 | 7,503 | 7,610 | 5,148 |
| Laravel 13.49.0 | 5,636 | 5,760 | 3,769 | 4,563 | 4,649 | 3,650 |

**Database work narrows the gap.** Slim edged the full Pair edition on the
public read. Pair led Slim by 1.3% on authenticated orders in the table.
The separate five-second run put Slim at 6,223 requests/s and Pair at
6,172 for the same orders workload. The full edition served 24,030 JSON
requests/s in that shorter check. Application code, network latency and
database load will affect production throughput.

[Summary CSV](summary.csv) · [Individual runs CSV](runs.csv)

The summary includes 1- and 4-client results, separate FastCGI measurements,
latency percentiles in microseconds and installed sizes.

## Authenticated p99 latency

[See the six Linux comparisons](tail.md) at `fd69ea5`. Using prepared
settings, both development builds had lower median p99 and higher
throughput than Slim 4.16.3 at 32, 64 and 128 clients in both series.
The full edition had a lower p99 in 26 of 30 rounds, Pair 5 API in 24.
The report also covers the default `.env` configuration, the published
alpha.2 controls and the [commands to reproduce the measurements](tail.md#reproduce).

## Prepared configuration and MySQL

[Compare the two startup paths](startup.md) on the `7da8195` development
build. The same authenticated GET returns all five public profile fields
and 20 orders. Each comparison includes Slim 4.16.3 and both Pair alpha.2
packages. The report includes all six Linux comparisons per configuration,
tail latency, installation size and [commands to repeat the run](startup.md#reproduce).

## Orders with a public profile

[Compare the full profile, display name and plain orders](profiles.md) on
the `37b613e` development build. The report includes both v5 editions,
their alpha.2 controls and Slim 4.16.3, with matched results at 32, 64
and 128 clients, latency percentiles and a [GET example](profiles.md#how-to-use-the-profile).

## Authenticated reads on Linux

This [v5 checkout](https://github.com/viames/pair/tree/1d4741f) is newer than
the published alpha.2. The [Linux run](https://github.com/viames/pair/actions/runs/52243307350)
checked **8,272,256 responses** in 300 timed windows, including 1,928,406 on
the orders endpoint. Pair 5 API occupied **914,645 bytes (893.2 KiB)** in the optimized
`vendor/` directory, including Composer and the CLI.

### Bearer and 20 orders

Each request verifies the token and owner and returns the first 20 orders
for that user. The clients alternate two users and check the status, content
type and body of every response. Rates are median HTTP requests/s across five
six-second windows. Bold marks the highest median in each row.

- **A** ran JSON, authenticated user ID and orders on one host per client count.
- **B** independently repeated orders at all three client counts on one host.
  Each load started with a fresh database and the same checks.

| Clients | Full alpha.2 | API alpha.2 | Full v5 | API v5 | Slim 4.16.3 | API vs Slim |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| A 32 | 2,387.16 | 2,398.23 | 2,460.13 | **2,468.82** | 2,419.61 | +2.03% |
| A 64 | 2,574.10 | 2,547.57 | 2,643.67 | **2,689.58** | 2,677.54 | +0.45% |
| A 128 | 2,291.87 | 2,286.55 | 2,378.73 | **2,390.24** | 2,339.47 | +2.17% |
| B 32 | 1,771.19 | 1,762.77 | **1,831.56** | 1,828.89 | 1,787.20 | +2.33% |
| B 64 | 1,766.06 | 1,757.15 | 1,821.09 | **1,821.40** | 1,786.81 | +1.94% |
| B 128 | 1,757.46 | 1,764.25 | 1,814.90 | **1,818.03** | 1,773.49 | +2.51% |

**Pair 5 API served 0.45–2.51% more requests/s than Slim** across the
six medians and led in 28 of 30 matched rounds. It improved on the API
alpha.2 control by 2.94–5.57%. The full checkout led Slim in five of six
medians. At 64 clients in A, Slim had lower p95 and p99 latency than both
editions. It also had a lower p99 than Pair API at 128 clients in A.

Each latency cell shows the median of the five p95 values followed by the
median of the five p99 values, in milliseconds. Wins count rounds with a
higher rate than Slim in the same round.

| Clients | Full v5 p95 / p99 | API v5 p95 / p99 | Slim p95 / p99 | Full wins | API wins |
| ---: | ---: | ---: | ---: | ---: | ---: |
| A 32 | 14.146 / 14.724 | 14.108 / 14.744 | 14.393 / 14.991 | 5/5 | 5/5 |
| A 64 | 26.626 / 28.851 | 26.597 / 29.425 | 25.896 / 27.878 | 1/5 | 3/5 |
| A 128 | 55.934 / 58.652 | 55.872 / 59.688 | 56.517 / 58.993 | 5/5 | 5/5 |
| B 32 | 18.865 / 19.698 | 18.907 / 19.925 | 19.359 / 20.207 | 5/5 | 5/5 |
| B 64 | 36.911 / 38.657 | 36.819 / 38.410 | 37.660 / 39.200 | 5/5 | 5/5 |
| B 128 | 72.958 / 80.053 | 72.747 / 76.767 | 75.206 / 82.465 | 5/5 | 5/5 |

### Bearer and user ID

The same authentication flow returns only the account ID. This removes
the orders query and reduces the response body.

| Clients | Full alpha.2 | API alpha.2 | Full v5 | API v5 | Slim 4.16.3 | API vs Slim |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 32 | 3,870.17 | 3,872.16 | 4,072.06 | **4,097.26** | 3,849.26 | +6.44% |
| 64 | 3,770.33 | 3,700.40 | 3,882.98 | **3,961.08** | 3,862.50 | +2.55% |
| 128 | 3,344.76 | 3,363.75 | **3,616.74** | 3,538.82 | 3,473.59 | +1.88% |

### When the response includes the customer's name

In a [separate local run](profile-cost.csv) with 32 clients, each response
included the owner's first and last name as well as the same 20 orders.
Pair 5 API served **5,929.66 requests/s** (−3.10% vs Slim) and the full build
served 5,891.29 (−3.73%). Slim served 6,119.63. Both v5 builds trailed Slim in
all five rounds. The published API and full editions served 6,101.02 and
6,103.63 respectively.

The checkout executed four statements including charset setup. The alpha.2
builds already load the full user, and the Slim fixture selected the two
additional fields in its existing token lookup. All three controls executed
three statements. This test ran on an Apple M4 with PHP 8.5.12, four FPM
workers, Apache 2.4.68 and MySQL 9.3.0. Compare only within this test.

### Reading the Linux results

- All hosts ran Ubuntu 24.04, Apache 2.4.58, four PHP 8.5.13 FPM workers
  and MySQL 8.0.46. Series A used Xeon 6975P-C, EPYC 9V45 and EPYC 9V74
  at 32, 64 and 128 clients respectively. Series B used one EPYC 7763.
  Compare applications within each row. Small gaps can reverse on other hosts.
- Pair checks token validity, ownership, account status and the failed-login
  threshold on every request. Slim uses the original PDO check. Both use the
  same parameterized orders query and execute three SQL statements including
  charset setup. Neither caches responses, tokens or access decisions.
- Pair reads the ID, policy and locale first. Reading other profile fields
  such as the full name costs one additional query with a fresh check of the
  session and policy. The [name test](#when-the-response-includes-the-customers-name) measures that cost.
- Timings exclude password login, token issuance, TLS, writes and throttling.
  [Separate HTTP checks](check_auth.py) enable rate limits, exercise the full
  profile and simulate revocation between reads.

Two earlier runs give context for the size of the gaps. With deferred
profile loading alone ([`8664c1a`](https://github.com/viames/pair/actions/runs/52240393495)),
Pair API ranged from 0.66% behind Slim to 0.36% ahead on orders. Combining
charset setup and the identity query on compatible connections
([`4819413`](https://github.com/viames/pair/actions/runs/52241157337)) gave
−2.16%, +2.45% and +0.93% at 32, 64 and 128 clients. The `1d4741f` checkout
also trims request setup and avoids transferring the same owner ID twice.
Each run has its own pinned alpha.2 controls. Hosts vary across runs.

[All Linux samples from the three runs](paired.csv) ·
[Reproduce and summarize the paired runs](#compare-a-checkout-under-load)

## Linux HTTP results for alpha.2

The benchmark of the [tagged source](https://github.com/viames/pair/tree/5.0.0-alpha.2)
(`a4bfb09`) recorded **3,293,436 checked responses** across all 27 cases
including Slim. Each cell shows requests per second in one 30-second window
after warm-up. Bold marks the highest rate in each row.

[Explore Linux results](https://viames.github.io/pair/docs/benchmarks/pair-5/?mode=linux) ·
[Linux samples and latency percentiles](linux.csv) (p50, p95 and p99 in microseconds)

| Clients | Workload | Pair 5 | Pair 5 API | Slim 4.16.3 |
| ---: | --- | ---: | ---: | ---: |
| 32 | JSON | 9,029 | **9,067** | 7,106 |
| 32 | Bearer profile | 3,216 | 3,180 | **3,221** |
| 32 | 20 orders with Bearer | **1,955** | 1,930 | 1,949 |
| 64 | JSON | 6,848 | **6,871** | 5,729 |
| 64 | Bearer profile | 2,713 | 2,717 | **2,723** |
| 64 | 20 orders with Bearer | 1,783 | 1,777 | **1,857** |
| 128 | JSON | 8,199 | **8,282** | 6,005 |
| 128 | Bearer profile | **2,753** | 2,737 | 2,686 |
| 128 | 20 orders with Bearer | 1,759 | 1,773 | **1,806** |

**Both Pair editions led on public JSON at all three client counts.** The
API edition ranged from 1.3% behind to 1.9% ahead of Slim on Bearer profiles
and trailed by 1.0–4.3% on authenticated orders. Small gaps can reflect
run-to-run variation. Pair loaded its user with the ORM while Slim used the
PDO fixture described in [the methodology](#how-we-measured). Login, token
creation, throttling and writes were excluded.

The [Linux run](https://github.com/viames/pair/actions/runs/52237164726) used
Ubuntu 24.04, Apache 2.4.58, four PHP 8.5.13 FPM workers and MySQL 8.0.46.
Each client count ran on its own four-vCPU host (Xeon 8370C at 32, EPYC 7763
at 64, Xeon 8573C at 128). Compare within a row. The three hosts cannot
establish how a single server scales. The CSV keeps the [earlier run](https://github.com/viames/pair/actions/runs/52236093477)
(`1e1413a`) separate by revision. Both runs measured local Composer mirrors
of the source, so metadata sizes differ slightly from Packagist.

## What the 25K+ figure measures

Each GET to `/api/json` boots the framework, routes the request and encodes
the same three-field record. There is no response cache or database query.

```json
{"id":501,"customer":"Customer 501","cents":50100}
```

The maintainer ran this test on 27 December 2026 using Pair 5 preview
`1e92f7f`. The 60-second run covered the full edition alone. The 16-client
comparison uses matching time windows across all frameworks.

## How we measured

- **Environment.** Apple M4, 10 CPU cores, 16 GB, macOS 27.3, Apache 2.4.68
  with HTTP/1.1 keep-alive over loopback, PHP 8.5.12 with four static FPM
  workers, OPcache on, JIT off and MySQL 9.3.0 on a private Unix socket.
  The clients and servers shared the same host. TLS was off.
- **Sampling.** After warm-up, each run shuffled all cases in three blocks.
  Each client issued one request at a time for about 150 ms per case and
  finished its current pair of requests. Each run's rate divides completed
  responses by total elapsed time across the three windows. Clients checked
  status, media type and body. The development build table uses the shuffled
  windows. The five- and 60-second checks have their own results.
- **Workloads.** HTML renders a small escaped fragment. Reads return 20 of
  1,000 indexed synthetic orders. The API key route uses the same PDO check
  everywhere. For Bearer requests, Pair loads the user through its native
  authentication and ORM. Other fixtures use a shared PDO handler that
  selects fewer fields. Two users alternate. The timed requests exclude
  password login, token issuance, throttling and writes.
- **Configuration.** Laravel caches configuration and routes. Symfony runs
  in production mode. CodeIgniter caches configuration and file locations.
  Slim uses `slim/psr7` 1.9.0. All installations use optimized Composer
  autoloaders without development dependencies.

## Package size and dependencies

A fresh Packagist install of `viames/pair-api:5.0.0-alpha.2` occupied
**890.7 KiB** (912,093 bytes across 205 files, including Composer and the CLI)
on PHP 8.5.12 with Composer 2.11.3. The earlier Apple M4 run measured
1,032,822 bytes against a budget of 1,048,576 bytes.

Both editions installed with zero additional Composer packages. The size
counts regular files in `vendor/` and excludes symlinks. Composer metadata
can vary by version and installation path.
See the [required PHP extensions](../../../README.md#requirements).

Run these commands in an empty directory to reproduce the Packagist measurement.

```sh
composer require viames/pair-api:5.0.0-alpha.2 --prefer-dist --no-plugins --no-scripts
composer install --no-dev -o --no-plugins --no-scripts
php -r '$bytes = 0; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("vendor")) as $f) if ($f->isFile() && !$f->isLink()) $bytes += $f->getSize(); echo $bytes, PHP_EOL;'
```

## Reproduce the comparison

[**Download the reproduction kit (ZIP)**](pair-5-http.zip?raw=1)

The kit contains both Pair packages from development build `1e92f7f`, seven
locked Composer projects, the fixtures, benchmark scripts and an offline chart.
Open `benchmark.html` for the recorded comparison.

For a fresh measurement, extract the ZIP into a new directory without spaces.
Use a regular user account with Python 3, Composer 2 with ZIP support, PHP CLI
and FPM, MySQL client and server, Apache and `apxs` on the path. The included
README lists the required modules and production settings. The scripts start
private services with synthetic data. Composer needs network access or a
populated cache for third-party packages.

```sh
shasum -a 256 -c SHA256SUMS
python3 -B prepare.py
python3 -B run.py pilot
python3 -B run.py main
python3 -B run.py sustained
python3 -B minute.py
python3 -B analyse.py
```

Compare `results/summary.csv` with `reference/summary.csv`. The `minute` row
contains the [60-second full-edition JSON test](#http-requests-per-second-with-16-clients).
The kit includes the original per-run rates. New runs generate their own
per-request traces.

## Compare a checkout under load

From the repository root, use the same requirements as the
[reproduction kit](#reproduce-the-comparison), including Apache with the event MPM.

```sh
python3 -B docs/benchmarks/pair-5/scale.py --clients 32 --seconds 30 --output scale-32.csv
```

Repeat with 64 and 128 clients and a fresh output name. The command measures
one 30-second window per case after warm-up, alternates two identities and
checks every response. The CSV includes p50, p95 and p99 (microseconds), rate,
SQL statement count, peak PHP memory and installed bytes. These measurements
rebuild Pair and Pair API from the checkout and preserve the original Slim
lock. They are separate from the published 16-client snapshot.

**Compare with alpha.2.** Include both pinned Packagist editions as controls.
The [Linux workflow](../../../.github/workflows/scale.yml) alternates five
six-second windows per case. Every app occupies each position once per
workload. Both Pair revisions use the same fixture, live account checks,
order query, two identities and response checks. Each client count runs
on its own Ubuntu host. Compare frameworks within a host.

```sh
python3 -B docs/benchmarks/pair-5/scale.py --clients 32 --with-alpha --rounds 5 --seconds 6 --output paired-32.csv
```

Repeat at 64 and 128 clients with distinct output names. To reproduce series
B, use one host for all three and add `--orders-only` to each command. This
still runs the complete set of warm-up, policy and SQL checks. Keep the
outputs separate from series A.

```sh
# Summarize the archived measurements, including all earlier revisions.
python3 -B docs/benchmarks/pair-5/paired.py
# Summarize fresh series A or B measurements in original execution order.
python3 -B docs/benchmarks/pair-5/paired.py paired-32.csv paired-64.csv paired-128.csv
python3 -B docs/benchmarks/pair-5/paired.py --orders-only orders-32.csv orders-64.csv orders-128.csv
# Check IP and token limits, profile reads and live revocation outside timing.
python3 -B docs/benchmarks/pair-5/check_auth.py
```

The [combined CSV](paired.csv) adds `revision` and `series` to the original
measurements. Series A is `matrix` and B is `orders`. Codes `pair` and `api`
are the two checkout builds. Codes `alpha` and `alphaapi` are the corresponding
Packagist controls. Percentages use the ratio of the two median rates.

For the opt-in GET profile and name cases, use the [profile commands](profiles.md#reproduce).
To measure both `.env` and `Application::fromConfig()`, use the
[configuration comparison](startup.md#reproduce).

Add `--p99` to `paired.py` to see the percentage difference between
median p99 latencies and how many of the five rounds beat Slim on p99.
A negative difference means lower latency. Run each series separately.

```sh
bench=docs/benchmarks/pair-5
python3 -B "$bench/paired.py" --p99 "$bench/tail-linux-a.csv"
python3 -B "$bench/paired.py" --p99 "$bench/tail-linux-b.csv"
```

To reproduce the separate 32-client test with deferred name loading, run the
following from the repository root. The [runner](profile_cost.py) adapts
a temporary copy of the kit and checks the additional SQL statement.
Use a new output name for each run.

```sh
python3 -B docs/benchmarks/pair-5/profile_cost.py names-32.csv
python3 -B docs/benchmarks/pair-5/paired.py --profile-cost names-32.csv
```
