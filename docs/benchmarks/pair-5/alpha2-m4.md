---
layout: default
title: Pair 5.0.0-alpha.2 on Apple M4
description: Six PHP workloads over HTTP/1.1 with 16 concurrent clients.
permalink: /docs/benchmarks/pair-5/alpha2-m4/
---

Measured on 28 December 2026. Each workload has a main and a confirmation
series of five independent starts. The interactive chart opens on
**Apple M4 · 5.0.0-alpha.2** with Public JSON and the main series selected.

## Public JSON

The home chart uses the main series. The confirmation repeated the same
procedure and produced the same ranking across all seven installations.

| Framework | Version | Main median (req/s) | Main run range (req/s) | Confirmation median (req/s) |
| --- | --- | ---: | ---: | ---: |
| Pair 5 API | 5.0.0-alpha.2 | 22,954 | 22,185–23,490 | 25,006 |
| Pair 5 | 5.0.0-alpha.2 | 21,471 | 19,193–23,331 | 24,723 |
| Slim | 4.16.3 | 20,425 | 17,958–21,552 | 21,833 |
| CakePHP | 5.4.6 | 13,404 | 11,071–14,168 | 14,644 |
| Symfony | 8.2.2 | 11,356 | 10,739–13,281 | 13,894 |
| CodeIgniter | 4.7.7 | 8,389 | 5,427–9,661 | 10,007 |
| Laravel | 13.49.0 | 4,806 | 4,209–5,259 | 5,332 |

Pair 5 full served 5.1% more requests per second than Slim in the main series
and 13.2% more in the confirmation. The API edition served 12.4% and 14.5%
more, respectively. The run ranges show the variation between starts.

[Summary CSV]({{ '/docs/benchmarks/pair-5/alpha2-m4-summary.csv' | relative_url }})
· [Per-run CSV]({{ '/docs/benchmarks/pair-5/alpha2-m4-runs.csv' | relative_url }})
· [Interactive comparison]({{ '/docs/benchmarks/pair-5/' | relative_url }}?mode=alpha2)

## 20 orders with Bearer

Each GET verifies an issued Bearer token and returns the first 20 orders for
its owner. Two synthetic users alternate. Both Pair editions use native
authentication and the ORM. The other fixtures use the shared PDO check.
All seven installations execute three SQL statements per request, including
connection charset setup.

| Framework | Version | Main (req/s) | Main p95 (ms) | Confirmation (req/s) | Confirmation p95 (ms) |
| --- | --- | ---: | ---: | ---: | ---: |
| Pair 5 API | 5.0.0-alpha.2 | 3,742 | 5.327 | 5,413 | 4.747 |
| Pair 5 | 5.0.0-alpha.2 | 3,611 | 5.505 | 5,030 | 4.849 |
| Slim | 4.16.3 | 3,593 | 5.493 | 5,329 | 4.896 |
| CakePHP | 5.4.6 | 3,278 | 6.040 | 4,922 | 5.185 |
| Symfony | 8.2.2 | 3,261 | 5.901 | 4,592 | 5.297 |
| CodeIgniter | 4.7.7 | 2,996 | 6.443 | 4,117 | 5.732 |
| Laravel | 13.49.0 | 2,248 | 8.416 | 3,090 | 7.331 |

Pair 5 API led Slim by 4.2% in the main series and 1.6% in the confirmation.
The full edition led Slim by 0.5% in the main series, and Slim led the
full edition in the confirmation. The individual runs show the spread.

The main series verified 53,798 responses and the confirmation verified
72,668. The largest client start delay was 1.086 ms and 0.968 ms,
respectively. The two pilots are excluded from both totals.

[Interactive comparison]({{ '/docs/benchmarks/pair-5/' | relative_url }}?mode=alpha2&workload=orders)
· [Orders summary CSV]({{ '/docs/benchmarks/pair-5/alpha2-m4-orders-summary.csv' | relative_url }})
· [Orders per-run CSV]({{ '/docs/benchmarks/pair-5/alpha2-m4-orders-runs.csv' | relative_url }})

## Four additional workloads

The main series verified 651,606 responses across these four workloads. The confirmation verified 652,996. Both counts exclude the pilots.

[Four-workload summary CSV]({{ '/docs/benchmarks/pair-5/alpha2-m4-workloads-summary.csv' | relative_url }})
· [Four-workload per-run CSV]({{ '/docs/benchmarks/pair-5/alpha2-m4-workloads-runs.csv' | relative_url }})

### Escaped HTML

A short HTML fragment with an escaped title. Each request uses zero SQL statements.

| Framework | Main (req/s) | Main p95 (ms) | Confirmation (req/s) | Confirmation p95 (ms) |
| --- | ---: | ---: | ---: | ---: |
| Pair 5 | 25,832 | 0.832 | 24,689 | 0.794 |
| Pair 5 API | 25,264 | 0.858 | 25,102 | 0.781 |
| Slim | 22,988 | 0.954 | 22,089 | 0.878 |
| CakePHP | 15,417 | 1.505 | 14,658 | 1.282 |
| Symfony | 14,305 | 1.563 | 13,757 | 1.571 |
| CodeIgniter | 10,713 | 1.938 | 9,992 | 1.974 |
| Laravel | 5,456 | 3.934 | 5,160 | 3.679 |

[Interactive comparison]({{ '/docs/benchmarks/pair-5/' | relative_url }}?mode=alpha2&workload=html)

### 20 public rows

Each installation returns the same 20 rows from 1,000 indexed records. The query and connection setup use two SQL statements.

| Framework | Main (req/s) | Main p95 (ms) | Confirmation (req/s) | Confirmation p95 (ms) |
| --- | ---: | ---: | ---: | ---: |
| Pair 5 API | 6,416 | 3.727 | 6,373 | 3.414 |
| Pair 5 | 6,278 | 3.625 | 6,365 | 3.361 |
| CakePHP | 5,771 | 4.264 | 5,411 | 4.315 |
| Symfony | 5,626 | 4.132 | 5,574 | 3.785 |
| Slim | 5,443 | 4.567 | 6,172 | 3.525 |
| CodeIgniter | 5,071 | 4.137 | 4,699 | 4.775 |
| Laravel | 3,570 | 5.873 | 3,668 | 5.036 |

[Interactive comparison]({{ '/docs/benchmarks/pair-5/' | relative_url }}?mode=alpha2&workload=catalog)

### API key

Two synthetic identities alternate. All seven fixtures use the same PDO key check and return the authenticated ID. Connection setup and lookup use two SQL statements.

| Framework | Main (req/s) | Main p95 (ms) | Confirmation (req/s) | Confirmation p95 (ms) |
| --- | ---: | ---: | ---: | ---: |
| Pair 5 | 12,909 | 1.697 | 12,976 | 1.451 |
| Slim | 12,294 | 1.888 | 12,091 | 1.695 |
| Pair 5 API | 11,761 | 1.794 | 12,984 | 1.480 |
| CakePHP | 9,053 | 2.289 | 9,355 | 2.057 |
| Symfony | 9,016 | 2.760 | 8,851 | 2.443 |
| CodeIgniter | 7,042 | 2.950 | 6,867 | 3.019 |
| Laravel | 4,462 | 4.671 | 4,176 | 4.628 |

[Interactive comparison]({{ '/docs/benchmarks/pair-5/' | relative_url }}?mode=alpha2&workload=key)

### Bearer profile

Each request verifies an issued Bearer token and returns the account ID. Pair uses native authentication and the ORM. The other fixtures use the shared PDO check. Connection setup and lookup use two SQL statements.

| Framework | Main (req/s) | Main p95 (ms) | Confirmation (req/s) | Confirmation p95 (ms) |
| --- | ---: | ---: | ---: | ---: |
| Pair 5 | 12,725 | 1.542 | 12,644 | 1.468 |
| Pair 5 API | 12,681 | 1.741 | 12,158 | 1.664 |
| Slim | 12,442 | 1.743 | 12,331 | 1.544 |
| CakePHP | 9,580 | 1.943 | 9,493 | 2.060 |
| Symfony | 9,100 | 3.102 | 8,999 | 2.349 |
| CodeIgniter | 6,890 | 3.627 | 7,260 | 3.217 |
| Laravel | 4,411 | 4.394 | 4,118 | 5.298 |

[Interactive comparison]({{ '/docs/benchmarks/pair-5/' | relative_url }}?mode=alpha2&workload=profile)

## Method

- Apple M4, 10 CPU cores, 16 GB, macOS 27.3. Apache 2.4.68 with the event MPM and HTTP keep-alive over loopback. PHP 8.5.12 with four static PHP-FPM workers, OPcache enabled and JIT disabled. MySQL 9.3.0 ran on a private socket.
- All frameworks used the original GET fixtures and optimized Composer autoloaders. Both Pair editions came from Packagist. The installed source references were [`a4bfb09`](https://github.com/viames/pair/tree/a4bfb09648b7e6557818d75dd330ae53a340023e) for the full edition and [`acada30`](https://github.com/viames/pair-api/tree/acada309a4a0439964d20b2c77a779e76f235b39) for API. The other five installations used the kit's unchanged dependency locks.
- Each workload had its own timing windows. Each series used five independent starts with three shuffled 150 ms windows per installation and the original warm-up and timing code. Each run divides validated responses by the combined elapsed time of its three windows. The rates are the median of those five runs. Latency percentiles use all individual samples for the series.
- Each timed response was checked for HTTP 200, the expected HTML or JSON media type and the exact expected body. Public JSON and HTML use zero SQL statements. The orders test checks the rows for the current identity. The timed requests used no response cache.
- Public JSON verified 231,738 responses in the main series and 257,562 in the confirmation. Its largest client start delays were 3.053 ms and 0.637 ms. The earlier preview snapshot used a separate session and also timed other workloads.

## Reproduce

Extract the [original kit](https://raw.githubusercontent.com/viames/pair/3e8dc56e73ce045baaf471828f83dd0e50f474ec/docs/benchmarks/pair-5/pair-5-http.zip)
into a fresh directory, following its runtime requirements. Choose the
[public JSON patch]({{ '/docs/benchmarks/pair-5/alpha2-m4.patch' | relative_url }}),
[Bearer orders patch]({{ '/docs/benchmarks/pair-5/alpha2-m4-orders.patch' | relative_url }})
or [four-workload patch]({{ '/docs/benchmarks/pair-5/alpha2-m4-workloads.patch' | relative_url }})
for the command below. Each selects its scenarios at 16 clients and keeps
their relative shuffled order from the original matrix.

```sh
shasum -a 256 -c SHA256SUMS
patch -p1 < /path/to/alpha2-m4.patch
python3 -B prepare.py slim laravel symfony ci cake

export COMPOSER_HOME="$PWD/.composer"
export XDEBUG_MODE=off

install_alpha() (
  cd "current/$1" || exit 1
  printf '{"require":{"%s":"5.0.0-alpha.2"}}\n' "$2" > composer.json
  rm composer.lock
  composer update --no-dev --no-progress --no-plugins --no-scripts \
    --prefer-dist --optimize-autoloader --no-interaction --no-audit
)

install_alpha pair viames/pair
install_alpha api viames/pair-api

python3 -B run.py pilot
python3 -B run.py main
python3 -B analyse.py
```

Check the Composer lock files for the two published references above. The
analysis reconciles the captured response traces against each timed window.
Use a fresh extraction to preserve the first series when repeating the test.

[Back to Pair]({{ '/' | relative_url }})
