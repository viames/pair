# Pair 5 vs Slim at the 99th percentile

[Source at fd69ea5](https://github.com/viames/pair/tree/fd69ea5) ·
[GitHub Actions](https://github.com/viames/pair/actions/runs/52321835614) ·
[CI](https://github.com/viames/pair/actions/runs/52321835593) ·
[Previous run](startup.md) · [Benchmark index](README.md)

[Interactive chart (HTML)](Pair-5-Slim-p99.html) ·
[Local comparison scripts and samples (ZIP)](Pair-5-p99-controllo.zip)

Both downloads are in Italian. Use GitHub’s **Download raw file** button
and open the chart offline. The ZIP includes the three Mac comparisons
with the previous code and instructions in `LEGGIMI.md`.

**Both Pair 5 development builds had lower p99 latency and higher
throughput than Slim in all six Linux comparisons with prepared settings.**
Median p99 was 2.85% to 6.84% lower for the full edition and 1.93% to
4.46% lower for Pair 5 API. With the default `.env` file the full edition
had lower p99 in six comparisons and the API edition in five.

Each authenticated HTTP GET returns five public fields of the current
customer and their first 20 orders. The two Pair 5 development builds
use [prepared PHP settings](../../../UPGRADE_V5.md#prepared-configuration)
and the [opt-in GET profile](profiles.md#how-to-use-the-profile).
The comparison includes Slim 4.16.3 and both published Pair alpha.2
packages. The results describe this development commit.

## Linux p99 with prepared settings

**Lower is better.** Each latency is in milliseconds. In one six-second
window, p99 is the response time at rank `ceil(0.99 × request count)`,
in ascending order. Each latency is the median of five such windows.
For the percentage columns, a negative number means Pair had a lower p99
than Slim on the same host. Bold marks the lowest p99 among the five builds.

- **A** used one runner per client count, with `.env` before prepared settings.
- **B** measured all three loads on another runner, reversing that order
  at every load. These are six comparisons across four profile hosts.

| Clients | Full alpha.2 | API alpha.2 | Full v5 | API v5 | Slim | Full vs Slim | API vs Slim |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| A 32 | 14.699 | 14.732 | 14.249 | **14.191** | 14.667 | -2.85% | -3.24% |
| A 64 | 29.191 | 29.202 | **27.980** | 28.049 | 29.052 | -3.69% | -3.45% |
| A 128 | 81.692 | 81.291 | **76.902** | 78.123 | 81.038 | -5.10% | -3.60% |
| B 32 | 16.629 | 16.789 | **15.502** | 16.318 | 16.639 | -6.84% | -1.93% |
| B 64 | 32.301 | 31.996 | **29.888** | 30.851 | 31.570 | -5.33% | -2.28% |
| B 128 | 67.389 | 68.129 | 63.018 | **62.603** | 65.529 | -3.83% | -4.46% |

### How often the result held

The last two columns count rounds in which each development build had
a strictly lower p99 than Slim. A 3/5 means three individual rounds,
regardless of which build had the lower median. The latency columns show
the median p50 and p95 in milliseconds.

| Clients | Full v5 p50 / p95 | API v5 p50 / p95 | Slim p50 / p95 | Full wins | API wins |
| --- | ---: | ---: | ---: | ---: | ---: |
| A 32 | 12.585 / 13.698 | 12.556 / 13.648 | 13.007 / 14.129 | 5/5 | 5/5 |
| A 64 | 25.905 / 27.299 | 25.944 / 27.345 | 26.847 / 28.360 | 5/5 | 5/5 |
| A 128 | 68.608 / 71.847 | 68.721 / 72.635 | 71.499 / 74.691 | 3/5 | 2/5 |
| B 32 | 13.506 / 14.692 | 14.394 / 15.609 | 14.600 / 15.902 | 5/5 | 4/5 |
| B 64 | 27.149 / 28.685 | 27.685 / 29.390 | 28.267 / 30.138 | 5/5 | 4/5 |
| B 128 | 59.344 / 62.046 | 58.513 / 60.778 | 60.569 / 63.041 | 3/5 | 4/5 |

The full edition beat Slim on p99 in **26 of 30 rounds** and Pair 5 API
in **24 of 30**. The distinction matters at 128 clients in series A.
Pair 5 API had a lower median p99 there, but Slim won three individual
rounds. Both editions had a lower median p95 in every comparison.

### Throughput

Median requests/s for the same windows. Higher is better. Bold marks
the highest rate. Each comparison uses its own Slim and alpha.2 controls.

| Clients | Full alpha.2 | API alpha.2 | Full v5 | API v5 | Slim | Full vs Slim | API vs Slim |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| A 32 | 2,443.80 | 2,447.47 | 2,534.88 | **2,542.70** | 2,455.54 | +3.23% | +3.55% |
| A 64 | 2,364.80 | 2,368.16 | **2,464.59** | 2,462.68 | 2,379.63 | +3.57% | +3.49% |
| A 128 | 1,778.20 | 1,766.44 | **1,859.51** | 1,847.48 | 1,787.03 | +4.06% | +3.38% |
| B 32 | 2,184.62 | 2,161.54 | **2,362.12** | 2,214.30 | 2,183.12 | +8.20% | +1.43% |
| B 64 | 2,199.18 | 2,229.03 | **2,349.87** | 2,310.67 | 2,256.95 | +4.12% | +2.38% |
| B 128 | 2,088.64 | 2,082.76 | 2,155.53 | **2,191.82** | 2,104.86 | +2.41% | +4.13% |

Both editions served more requests per second than Slim in **30 of 30
rounds**. Across the six tests, median throughput was 2.41% to 8.20%
higher for Pair 5 and 1.43% to 4.13% higher for Pair 5 API.

## Default configuration

The development builds read `.env` for each request. The table shows
median p99 in milliseconds with the same response and checks.

| Clients | Full alpha.2 | API alpha.2 | Full v5 | API v5 | Slim | Full vs Slim | API vs Slim |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| A 32 | 14.738 | 14.704 | **14.448** | 14.461 | 14.703 | -1.74% | -1.64% |
| A 64 | 29.245 | 29.333 | **28.556** | 28.613 | 29.238 | -2.33% | -2.14% |
| A 128 | **79.065** | 85.558 | 81.765 | 82.769 | 83.666 | -2.27% | -1.07% |
| B 32 | 16.013 | 16.404 | 15.731 | **15.589** | 16.287 | -3.41% | -4.28% |
| B 64 | 33.076 | 34.853 | **32.053** | 32.783 | 32.576 | -1.60% | +0.64% |
| B 128 | 67.236 | 69.777 | **64.582** | 66.407 | 66.514 | -2.91% | -0.16% |

At B 64, Pair 5 API had a 32.783 ms p99, 0.64% higher than Slim's
32.576 ms. It led the other five comparisons. On throughput, the full
edition led in all six and the API edition in four.

## All workloads

Each cell counts comparisons against Slim. A win is a lower p99 for the
first two columns or higher throughput for the last two. The ID and
public JSON controls ran in series A only.

| Configuration and response | Full p99 | API p99 | Full requests/s | API requests/s |
| --- | ---: | ---: | ---: | ---: |
| PHP · profile and orders | 6/6 | 6/6 | 6/6 | 6/6 |
| `.env` · profile and orders | 6/6 | 5/6 | 6/6 | 4/6 |
| `.env` · name and orders | 3/6 | 2/6 | 4/6 | 4/6 |
| `.env` · orders | 5/6 | 5/6 | 6/6 | 6/6 |
| `.env` · account ID | 3/3 | 3/3 | 3/3 | 3/3 |
| `.env` · public JSON | 3/3 | 3/3 | 3/3 | 3/3 |

The [first name-and-orders control job](https://github.com/viames/pair/actions/runs/52321835614/job/161818300080)
stopped on HTTP 500 responses during Slim's first 64-client window.
The logs did not establish the cause. The [retry](https://github.com/viames/pair/actions/runs/52321835614/job/161830213644)
repeated that entire job on the same commit. Only the complete retry
contributes to the series B name-and-orders row. All six full-profile
comparisons and their file-based controls come from the first attempt.

[Linux A CSV](tail-linux-a.csv) · [Linux B CSV](tail-linux-b.csv)

## Local check

The same prepared profile test ran separately on an Apple M4 with 32
clients, PHP 8.5.12, four FPM workers, Apache 2.4.68 and MySQL 9.3.0.
The p50, p95 and p99 columns are in milliseconds. [Mac CSV](tail-mac.csv)

| Build | Requests/s | p50 | p95 | p99 | p99 vs Slim | Lower p99 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Pair 5 | 6,611.05 | 4.787 | 5.580 | 6.865 | +1.30% | 3/5 |
| Pair 5 API | 6,781.60 | 4.690 | 5.327 | 6.567 | -3.10% | 2/5 |
| Slim | 6,391.56 | 5.034 | 5.479 | 6.777 | — | — |
| Pair 5 alpha.2 | 6,402.16 | 4.976 | 5.561 | 6.586 | -2.82% | 1/5 |
| Pair 5 API alpha.2 | 6,529.78 | 4.881 | 5.487 | 6.910 | +1.97% | 1/5 |

On this machine the full edition's p99 was 1.30% higher than Slim's.
Pair 5 API's was 3.10% lower. Both delivered higher throughput.

### Direct comparison with the previous code

In [three separate checks on the same Mac](tail-before.csv), the two
alpha.2 slots instead ran copies of the development builds with the four
changed PHP files restored from [`d8803c1`](https://github.com/viames/pair/compare/d8803c1...fd69ea5).
All four Pair builds used prepared settings. The client count, rotation,
responses, SQL checks and window lengths stayed the same.

| Change in median p99 vs previous code | Run 1 | Run 2 | Run 3 |
| --- | ---: | ---: | ---: |
| Full edition | +58.46% | −5.51% | +17.47% |
| API edition | +23.30% | −13.51% | −37.15% |

These 2,639,650 responses provide **no consistent evidence of a p99
improvement over the previous code** on the Mac. They are excluded from
the Linux and alpha.2 comparisons. In this separate CSV, match `pair` to
`before` and `api` to `beforeapi` within each trial. The changes above use
the ratio of the two medians for `p99_us`, minus one, as a percentage.

## What changed

Pair now filters server metadata while collecting HTTP headers, parses
the standard action directly and processes only the remaining route
parameters. With tracing off, dispatch no longer builds the trace callback
and attributes. Both paths call the same controller middleware.

The [HTTP runner](scale.py), [profile fixture](profile_cost.py),
[security checks](check_auth.py), SQL and indexes are unchanged from the
[previous comparison](startup.md). The [summary tool](paired.py) now
compares p99 before rounding and counts wins in matched rounds. A tie
does not count as a win.

## Scope and limitations

The six completed jobs used Ubuntu 24.04, Apache 2.4.58, four PHP 8.5.13
FPM workers and MySQL 8.0.46. Series A used Xeon 6975P-C, Xeon 6975P-C and
EPYC 7763 at 32, 64 and 128 clients. Series B used EPYC 9V74 for both
profile configurations, EPYC 9V45 for names and Xeon 8370C for plain orders.

The clients checked **14,464,896 Linux responses** in 750 timed windows.
The full-profile tests counted **2,015,454** responses in the prepared
series and 1,984,758 in the `.env` series, across all five builds.
Only the two development builds changed startup paths. Slim used
inline PDO settings throughout and the alpha.2 builds read `.env`.

The optimized Pair 5 API installation occupied **917,386 bytes
(895.9 KiB)** including
Composer's autoloader and the CLI, 4,214 bytes below 900 KiB.
Composer metadata can vary between installations.

- Clients alternate two synthetic accounts and check HTTP status, content
  type and exact response bytes, including one nullable email. Each authenticated read
  checks the token, expiry, revocation, owner, account status and failed-login
  limit. The final statement binds the verified owner's ID against the
  same 1,000 indexed orders in every build.
- For profile and orders, the harness checks the three SQL statements
  before timing. Each request uses a fresh MySQL session. No response
  or token cache is involved.
- IP and token quotas are exercised separately in both configuration modes.
  The timed path excludes throttling, login, issuance, writes and TLS.
- Each application occupies each position once over five rounds. These
  short, closed-loop tests measure end-to-end HTTP latency on shared
  runners. A median win does not guarantee a lower p99 in every round.
  Host speed and scheduling vary between runs. Comparing different runs
  cannot isolate the effect of a code change.

## Reproduce

From the repository root at `fd69ea5`, follow the
[prerequisites](README.md#reproduce-the-comparison). Use fresh output
filenames. The [workflow](../../../.github/workflows/scale.yml) gives the
exact order, hosts per workload and additional controls.

```sh
bench=docs/benchmarks/pair-5
python3 -B "$bench/check_auth.py"
python3 -B "$bench/check_auth.py" --configured
for n in 32 64 128; do
  python3 -B "$bench/scale.py" --clients "$n" --with-alpha --orders-payload profile --rounds 5 --seconds 6 --output "file-$n.csv"
  python3 -B "$bench/scale.py" --clients "$n" --with-alpha --orders-payload profile --rounds 5 --seconds 6 --configured --output "prepared-$n.csv"
done
python3 -B "$bench/paired.py" --p99 file-*.csv prepared-*.csv
```

For series A run each client count on its own host. For series B use a
single different host and put the prepared command first. Keep each
series in a separate directory.

To recalculate the published figures, use a checkout containing the
Linux A, Linux B and Mac CSVs. The default output is unchanged.
With `--p99` the last two columns give the p99 difference relative to Slim and the number of rounds
with a lower p99. `wins` still counts throughput wins.

```sh
bench=docs/benchmarks/pair-5
for sample in tail-linux-a tail-linux-b tail-mac; do
  python3 -B "$bench/paired.py" --p99 "$bench/$sample.csv"
done
```

CSV files preserve execution order within each case and add revision
and series where absent. `configured` and `public` identify the prepared
and file-based full profile runs. `display` returns the name with orders.
`matrix` covers JSON, ID-only (`route=profile`) and orders. `orders` marks
the separate plain-orders repeat. `pair` and `api` are the development
builds. `alpha` and `alphaapi` are the published controls.
