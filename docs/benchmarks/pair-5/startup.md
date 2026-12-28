# Pair 5 and Slim with a full customer profile

[Source at 7da8195](https://github.com/viames/pair/tree/7da8195) ·
[GitHub Actions](https://github.com/viames/pair/actions/runs/52307172010) ·
[CI](https://github.com/viames/pair/actions/runs/52307172048) ·
[Earlier profile run](profiles.md) · [All benchmarks](README.md)

With prepared PHP settings, **both Pair 5 development builds served more
requests per second than Slim 4.16.3 in all six Linux comparisons** of
the authenticated profile and 20 orders. The full edition led by 1.60%
to 3.90% and Pair 5 API by 0.81% to 3.79%. With the default `.env` file,
each led in four of six. These comparisons use median throughput.

Each authenticated HTTP GET returns the customer's ID, username, email,
first name, surname and 20 of their orders. This is the complete built-in
public profile. The client alternates two synthetic owners and checks the
status, media type and exact response bytes, including a nullable email.

## Linux results

The five applications rotate positions over five six-second windows at
each load. The tables report median requests/s. Bold marks the highest
median in each row. Comparisons use the ratio of the two medians within
a row. Each row has its own Slim 4.16.3 and published Pair alpha.2 controls.

- **A** ran all workloads on one machine per client count. It measured
  `.env` before the prepared configuration.
- **B** repeated all three client counts on one machine for the full profile.
  It reversed that order at each load.

### Prepared configuration

The two development builds use [`Application::fromConfig()`](../../../UPGRADE_V5.md#prepared-configuration).
Before starting the FPM pool, the test parses the synthetic settings with
Pair's own `.env` loader, starting with an empty `$_ENV`. It passes those
typed values through the test application's PHP entry point. The file is
removed from those two temporary installations. No user or token is preloaded.

| Clients | Full alpha.2 | API alpha.2 | Full v5 | API v5 | Slim | Full vs Slim | API vs Slim |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| A 32 | 2,370.87 | 2,374.30 | 2,491.45 | **2,505.03** | 2,421.37 | +2.89% | +3.46% |
| A 64 | 1,779.81 | 1,775.88 | **1,867.99** | 1,866.11 | 1,797.94 | +3.90% | +3.79% |
| A 128 | 2,361.42 | 2,368.17 | **2,480.85** | 2,473.29 | 2,387.75 | +3.90% | +3.58% |
| B 32 | 2,695.93 | 2,684.26 | **2,839.14** | 2,817.02 | 2,794.52 | +1.60% | +0.81% |
| B 64 | 2,579.42 | 2,615.84 | **2,737.85** | 2,724.22 | 2,651.85 | +3.24% | +2.73% |
| B 128 | 2,713.31 | 2,721.02 | **2,846.00** | 2,828.45 | 2,769.09 | +2.78% | +2.14% |

Each latency cell shows the median of the five p95 values, then the median
of the five p99 values, in milliseconds. Lower is better. Wins count rounds
where the v5 edition served more requests/s than Slim in the same round.

| Clients | Full v5 p95 / p99 | API v5 p95 / p99 | Slim p95 / p99 | Full wins | API wins |
| --- | ---: | ---: | ---: | ---: | ---: |
| A 32 | 13.858 / 14.644 | 13.766 / 14.439 | 14.232 / 14.898 | 5/5 | 5/5 |
| A 64 | 35.968 / 37.563 | 35.949 / 37.224 | 37.578 / 39.298 | 5/5 | 5/5 |
| A 128 | 53.263 / 55.873 | 53.611 / 55.854 | 55.601 / 58.529 | 5/5 | 5/5 |
| B 32 | 12.524 / 14.692 | 12.432 / 14.712 | 12.448 / 13.543 | 5/5 | 3/5 |
| B 64 | 25.116 / 28.079 | 25.271 / 27.924 | 25.716 / 27.644 | 5/5 | 4/5 |
| B 128 | 46.829 / 52.528 | 47.347 / 54.609 | 49.050 / 51.080 | 4/5 | 5/5 |

The full edition led Slim in 29 of 30 rounds. Pair 5 API led in 27.
Both had lower p95 latency in every row except the full edition at B 32.
For p99, both Pair editions led in series A and Slim led in series B.
Compared with their own published alpha.2 controls, the full edition
gained 4.89% to 6.14% and Pair 5 API gained 3.95% to 5.51%.

### Default file configuration

Both development builds read `.env` in the usual way. The same application
code, server configuration, live token policy and query execute in both
modes. Slim uses its usual inline PDO configuration throughout. The two
alpha.2 controls use their normal `.env` bootstrap throughout.

| Clients | Full alpha.2 | API alpha.2 | Full v5 | API v5 | Slim | Full vs Slim | API vs Slim |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| A 32 | 2,386.01 | 2,382.73 | **2,454.18** | 2,449.41 | 2,424.52 | +1.22% | +1.03% |
| A 64 | 1,761.71 | 1,757.65 | 1,805.80 | **1,812.19** | 1,777.38 | +1.60% | +1.96% |
| A 128 | 2,346.25 | 2,359.39 | 2,425.45 | **2,428.87** | 2,394.73 | +1.28% | +1.43% |
| B 32 | 2,661.50 | 2,637.47 | 2,674.01 | 2,674.99 | **2,696.98** | -0.85% | -0.82% |
| B 64 | 2,604.31 | 2,591.63 | 2,666.43 | 2,655.59 | **2,667.35** | -0.03% | -0.44% |
| B 128 | 2,742.92 | 2,751.15 | **2,834.32** | 2,811.73 | 2,805.40 | +1.03% | +0.23% |

Slim led at 32 and 64 clients in series B. Both v5 editions led in the
other four rows and in 21 of the 30 rounds each. In every comparison,
switching to prepared settings improved each edition's throughput
relative to the corresponding Slim control.

### All workloads

For each development build, the count is the number of medians ahead of
Slim and the range includes every throughput difference for that workload.
The ID and JSON controls ran in series A only.

| Configuration and response | Full v5 | Full vs Slim | API v5 | API vs Slim |
| --- | ---: | ---: | ---: | ---: |
| Prepared · profile + orders | 6/6 | +1.60% to +3.90% | 6/6 | +0.81% to +3.79% |
| `.env` · profile + orders | 4/6 | -0.85% to +1.60% | 4/6 | -0.82% to +1.96% |
| `.env` · name + orders | 3/6 | -0.63% to +1.50% | 3/6 | -1.15% to +1.44% |
| `.env` · orders | 3/6 | -1.18% to +1.65% | 4/6 | -1.96% to +1.61% |
| `.env` · account ID | 3/3 | +2.94% to +4.07% | 3/3 | +3.12% to +4.07% |
| `.env` · public JSON | 3/3 | +19.28% to +20.72% | 3/3 | +18.98% to +20.56% |

[Linux A CSV](startup-linux-a.csv) · [Linux B CSV](startup-linux-b.csv)

## Local check

The same commit ran sequentially at 32 clients on an Apple M4 with PHP
8.5.12, four FPM workers, Apache 2.4.68 and MySQL 9.3.0. Compare within
each row. These samples are separate from Linux. [Apple M4 CSV](startup-mac.csv)

| Startup | Full v5 | API v5 | Slim | Full vs Slim | API vs Slim | Full wins | API wins |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| `.env` | 6,826.76 | 6,906.51 | 6,536.45 | +4.44% | +5.66% | 5/5 | 4/5 |
| Prepared | 4,567.28 | 5,746.47 | 4,923.46 | -7.23% | +16.72% | 2/5 | 5/5 |

The full edition trailed Slim in the prepared local run. Even Slim's median
dropped about 25% from the first session to the second.
The results above include all windows.
Use runs on the target hardware to evaluate your deployment.

## Scope and limits

All six GitHub runners used Ubuntu 24.04, Apache 2.4.58, four PHP 8.5.13
FPM workers and MySQL 8.0.46. Series A ran on EPYC 9V74, EPYC 7763 and
EPYC 9V74 at 32, 64 and 128 clients. Series B used EPYC 9V45 for both
profile configurations, EPYC 9V45 for names and EPYC 9V45 for plain orders.

The clients verified **14,194,930 Linux responses** in 750 timed windows.
Of these, 2,244,562 returned the full profile in the prepared test
and 2,222,850 in the `.env` control. The optimized Pair 5 API installation
measured **917,227 bytes (895.7 KiB)**, including the autoloader and CLI.
That leaves 4,373 bytes below the 900 KiB limit. Composer metadata varies.

- Both v5 modes use the [opt-in GET profile](profiles.md#how-to-use-the-profile)
  at authentication time. The ordinary deferred `User` read continues to check
  the session and account policy. Each request verifies the token's expiry,
  revocation, owner, account status and failed-login limit. Slim uses the
  kit's PDO handler. The order query binds the authenticated owner's ID
  against 1,000 indexed synthetic orders.
- The harness verifies three SQL statements for this request before timing
  begins. They set the charset, look up the token and owner, and fetch orders.
  A normal database request opens a fresh MySQL session. When the driver
  requires separate statements, Pair can now initialize that same connection
  without opening a second one.
  A separate local MySQL check counted two successful PDO connections at
  `3e8dc56` and one at `7da8195` with native prepares and with a simulated
  rejection of the combined statement. The ordinary path opened one on
  both builds. These HTTP results do not isolate the cost of reconnecting.
- Login, token issuance, writes, TLS and rate limiting are outside the timed
  path. [Separate HTTP checks](check_auth.py) exercise the token and IP
  quotas, live revocation and denial cases in both configuration modes.
- These are short local-network tests. Host differences, background load
  and database latency can reverse small gaps. The two modes run sequentially
  with separate controls, so differences between their absolute rates also
  reflect changes in system load. Results describe the development commit.

## Reproduce

Use the [prerequisites](README.md#reproduce-the-comparison) from the
repository root at `7da8195`. The [workflow](../../../.github/workflows/scale.yml)
runs the same scripts on Ubuntu. Use fresh output filenames.

```sh
bench=docs/benchmarks/pair-5
python3 -B "$bench/check_auth.py"
python3 -B "$bench/check_auth.py" --configured
for n in 32 64 128; do
  python3 -B "$bench/scale.py" --clients "$n" --with-alpha --orders-payload profile --rounds 5 --seconds 6 --output "file-$n.csv"
  python3 -B "$bench/scale.py" --clients "$n" --with-alpha --orders-payload profile --rounds 5 --seconds 6 --configured --output "prepared-$n.csv"
done
python3 -B "$bench/paired.py" file-*.csv prepared-*.csv
```

To match series B, use a second host for all three client counts. Run
the `--configured` command first inside the loop. Store the outputs in
a separate directory. The workflow also measures the other control routes.

For the archived samples use the `v5` checkout containing the three CSVs.
Keep the series separate to avoid mixing hosts.

```sh
bench=docs/benchmarks/pair-5
for sample in startup-linux-a startup-linux-b startup-mac; do
  python3 -B "$bench/paired.py" "$bench/$sample.csv"
done
```

The CSVs preserve sample order within each case and add revision and series
where missing. `configured` and `public` identify the prepared and file-based
full profile tests respectively. `display` returns the name with orders.
`matrix` covers JSON, ID-only (`route=profile`) and orders. `orders` marks
the separate plain-orders repeat. `pair` and `api` are the development
builds. `alpha` and `alphaapi` are the pinned Packagist controls.
