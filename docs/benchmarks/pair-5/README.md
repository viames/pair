# Pair 5 HTTP benchmark

**25,046 public JSON requests per second** in a 60-second local HTTP test
of the full Pair 5 preview. The clients checked all 1,502,810 responses.

Apple M4 · 4 PHP-FPM workers · 16 concurrent clients\
**0.627 ms** median latency · **0.760 ms** p95 latency

[**Explore the interactive comparison**](https://viames.github.io/pair/docs/benchmarks/pair-5/)

[Apple M4 comparison](#http-requests-per-second-with-16-clients) ·
[Linux alpha.2](#linux-http-results-for-alpha2) ·
[Methodology](#how-we-measured) ·
[Reproduce](#reproduce-the-comparison)

## HTTP requests per second with 16 clients

Apple M4 · Pair 5 preview `1e92f7f` · Median across five independent starts per workload.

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
  status, media type and body. The separate five- and 60-second runs do not
  contribute to the table.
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

The kit contains both measured Pair packages, seven locked Composer projects,
the fixtures, benchmark scripts and an offline chart. Open `benchmark.html`
for the recorded comparison.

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
contains the full-edition JSON test reported at the top of this page. The kit
includes the original per-run rates. New runs generate their own per-request
traces.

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
