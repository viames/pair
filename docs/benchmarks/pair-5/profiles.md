# Bearer profile and 20 orders

[Pair 5 development source](https://github.com/viames/pair/tree/37b613e) ·
[GitHub Actions](https://github.com/viames/pair/actions/runs/52246877943) ·
[Tests](https://github.com/viames/pair/actions/runs/52246877905) ·
[All benchmarks](README.md)

**Pair 5 and Pair 5 API each led Slim 4.16.3 in three of six Linux
comparisons** for the full profile and 20 orders. Both led at all three
loads in series A. Slim led at all three in series B. The gap for Pair 5 API
ranged from 2.40% behind to 2.25% ahead. Both editions improved on their
own alpha.2 controls in every row.

Each authenticated GET returns the signed-in customer's `id`, `username`,
`email`, `name` and `surname` with 20 of their orders. This is the complete
built-in public profile. Only the owner sees it. The five applications
return the same JSON, including one account with a null email address.

## Linux results

The numbers are median HTTP requests/s across five six-second windows.
Each row compares applications on the same host. Bold marks the highest
median. The margins compare each v5 median with Slim 4.16.3 in that row.
The two alpha.2 columns use the corresponding published packages.

- **A** used one runner per client count for all workloads.
- **B** repeated 32, 64 and 128 clients on one independent runner per workload.

### Full public profile

| Clients | Full alpha.2 | API alpha.2 | Full v5 | API v5 | Slim | Full vs Slim | API vs Slim |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| A 32 | 2,398.31 | 2,384.86 | **2,444.88** | 2,442.93 | 2,402.66 | +1.76% | +1.68% |
| A 64 | 2,392.58 | 2,391.90 | 2,467.24 | **2,467.97** | 2,425.61 | +1.72% | +1.75% |
| A 128 | 2,101.09 | 2,106.38 | 2,153.23 | **2,162.62** | 2,115.13 | +1.80% | +2.25% |
| B 32 | 2,913.07 | 2,920.17 | 3,012.63 | 2,974.43 | **3,047.54** | -1.15% | -2.40% |
| B 64 | 2,854.94 | 2,842.42 | 2,900.77 | 2,919.40 | **2,953.48** | -1.78% | -1.15% |
| B 128 | 2,957.75 | 2,961.76 | 3,009.12 | 3,002.60 | **3,020.83** | -0.39% | -0.60% |

Each latency cell gives the median of the five p95 values, then the median
of the five p99 values, in milliseconds. Lower is better. A win means the
edition served more requests/s than Slim in the same round.

| Clients | Full v5 p95 / p99 | API v5 p95 / p99 | Slim p95 / p99 | Full wins | API wins |
| --- | ---: | ---: | ---: | ---: | ---: |
| A 32 | 14.207 / 14.708 | 14.193 / 14.832 | 14.484 / 15.078 | 5/5 | 5/5 |
| A 64 | 27.320 / 28.629 | 27.121 / 28.124 | 27.805 / 28.778 | 5/5 | 5/5 |
| A 128 | 61.136 / 62.832 | 61.214 / 62.406 | 62.602 / 64.262 | 5/5 | 5/5 |
| B 32 | 11.567 / 12.495 | 11.701 / 12.690 | 11.432 / 12.061 | 2/5 | 0/5 |
| B 64 | 23.493 / 25.068 | 23.134 / 23.993 | 23.137 / 24.570 | 2/5 | 2/5 |
| B 128 | 44.849 / 47.835 | 44.779 / 45.653 | 44.715 / 46.378 | 1/5 | 1/5 |

The full edition led Slim in 20 of 30 rounds. Pair 5 API led in 18.
Against their own alpha.2 controls, the full edition gained 1.61–3.42%
and Pair 5 API gained 1.38–3.18%. Both had lower p95 and p99 latency than
Slim in series A. In series B Slim had lower p95 and p99 than the full
edition. Pair 5 API had lower p99 than Slim at 64 and 128 clients.

### Display name and orders

These responses replace the five fields with the customer's full name.
Slim selects only the two name columns in addition to the account checks.
Pair reads the public profile with the verified token.

| Clients | Full alpha.2 | API alpha.2 | Full v5 | API v5 | Slim | Full vs Slim | API vs Slim |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| A 32 | 2,397.50 | 2,396.21 | 2,441.97 | **2,453.13** | 2,415.94 | +1.08% | +1.54% |
| A 64 | 2,372.56 | 2,389.58 | 2,448.59 | **2,451.87** | 2,421.48 | +1.12% | +1.26% |
| A 128 | 2,068.92 | 2,072.65 | 2,125.94 | **2,126.27** | 2,105.27 | +0.98% | +1.00% |
| B 32 | 2,143.59 | 2,136.92 | **2,217.12** | 2,184.76 | 2,182.78 | +1.57% | +0.09% |
| B 64 | 2,175.92 | 2,174.75 | **2,221.62** | 2,208.95 | 2,170.91 | +2.34% | +1.75% |
| B 128 | 2,145.62 | 2,148.26 | **2,183.47** | 2,178.33 | 2,164.88 | +0.86% | +0.62% |

Both editions led Slim in all six medians. The full edition won 24 of
30 rounds and Pair 5 API won 23. The smallest API margin was only 0.09%.

### Controls

Each count shows how many same-host medians beat Slim. The ranges cover
all measured throughput differences, including losses.

| Response | Full wins | Full vs Slim | API wins | API vs Slim |
| --- | ---: | ---: | ---: | ---: |
| 20 orders | 4/6 | -0.61% to +2.02% | 5/6 | -0.11% to +1.83% |
| User ID | 3/3 | +4.75% to +5.88% | 3/3 | +3.45% to +6.14% |
| Public JSON | 3/3 | +21.12% to +38.24% | 3/3 | +20.00% to +38.26% |

[Series A samples](profile-linux-a.csv) · [Series B samples](profile-linux-b.csv)

## Local check on Apple M4

At 32 clients on macOS, the first case reads `$owner->fullName` via the ORM.
The second returns exactly the same bytes from the profile read during
authentication. The third returns the five fields. Columns show median
requests/s and the number of SQL statements in each v5 request.

| Response | SQL | Full v5 | API v5 | Slim | Full vs Slim | API vs Slim |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Deferred name | 4 | 5,634.04 | 5,635.13 | 6,074.49 | -7.25% | -7.23% |
| Name at authentication | 3 | 6,083.29 | 6,059.83 | 5,836.27 | +4.23% | +3.83% |
| Full public profile | 3 | 5,909.11 | 6,136.84 | 5,824.73 | +1.45% | +5.36% |

The three local tests ran sequentially on PHP 8.5.12 with four FPM workers.
Each includes its own Slim and alpha.2 controls. System load can differ
between tests. Compare applications within a row. [Local samples](profile-mac.csv)

## How to use the profile

This feature is opt-in on `v5` after alpha.2. Declare the GET action on
the controller and use the authenticated owner's ID for the query.

```php
public const array BEARER_PROFILE_ACTIONS = ['orders'];

/** Return the signed-in customer's own profile and orders. */
public function ordersAction(): \Pair\Http\JsonResponse {
	$owner = $this->requireAuth();
	$profile = $this->bearerProfile ?? $this->mobileAuthUserSnapshot($owner);
	$orders = \Pair\Orm\Database::load(
		'SELECT id, cents FROM orders WHERE user_id = ? ORDER BY id LIMIT 20',
		[$owner->id]
	);

	return $this->jsonResponse(['profile' => $profile, 'orders' => $orders]);
}
```

The profile describes the account at authentication time. Use it only for
fields the caller may see. Keep authorization checks in place. Use the
ordinary `User` for later changes, custom serialization and fresh reads.
The first deferred profile read still rechecks the live session and account
policy. The snapshot does not initialize that object.

The snapshot is absent on writes, account actions, undeclared routes, custom
application or user classes and actions with application middleware registered
via `middleware()`. Removing the action from the list restores the fallback
without a migration. The built-in throttle works in either mode.

## What was measured

The [28 December 2026 run](https://github.com/viames/pair/actions/runs/52246877943)
checked **13,028,800 responses** in 600 Linux windows, including
2,389,482 for the full profile and orders. All six runners used Ubuntu 24.04,
Apache 2.4.58, four PHP 8.5.13 FPM workers and MySQL 8.0.46.
Series A ran on Xeon 6975P-C, EPYC 9V74 and Xeon 6973P-C at 32, 64
and 128 clients respectively. Series B used EPYC 9V45 for the full
profile, Xeon 6973P-C for names and EPYC 9V45 for plain orders.

Pair 5 API installed from the checkout occupied **915,885 bytes
(894.4 KiB)** in optimized `vendor/`, including the autoloader and CLI.
That leaves 5,715 bytes below 900 KiB. Composer metadata can vary.

- [The runner](scale.py) alternates two identities against 1,000 synthetic
  orders. It checks status, content type and body for every timed response.
  It rotates the five applications so each occupies every position once.
  No results from different machines are averaged.
- Pair checks expiry, revocation, ownership, account state and the failed-login
  threshold on every request. Slim uses the fixture's PDO implementation.
  All five use the same parameterized orders query. The harness verifies
  three statements before timing each optimized case (charset setup, live
  authentication and orders). It also checks the fourth statement in the
  deferred case. Neither tokens nor responses are cached between requests.
- Login, token issuance, writes, TLS and rate limiting are outside the timed
  path. [Separate HTTP checks](check_auth.py) exercise the IP and token limits,
  rejected requests, middleware and revocation before a deferred read on
  both v5 editions. The tests use isolated services and synthetic data.
- Margins describe this run. Short samples and shared hosts can reverse
  small differences. Check wins and latency alongside throughput.

## Reproduce

Use the [local prerequisites](README.md#reproduce-the-comparison) from the
repository root at `37b613e`. The [workflow](../../../.github/workflows/scale.yml)
shows the exact Linux jobs. These commands run the primary case from a clean
checkout with a fresh output name.

```sh
bench=docs/benchmarks/pair-5
python3 -B "$bench/check_auth.py"
python3 -B "$bench/scale.py" --clients 32 --seconds 6 --rounds 5 --with-alpha --orders-payload profile --output profile-32.csv
python3 -B "$bench/paired.py" profile-32.csv
```

Repeat at 64 and 128 clients. Use `--orders-payload names` for the display
name, `--orders-payload deferred` for the earlier ORM path or `--orders-only`
for plain orders. Omit those options for the three original controls.
For the archived results, use a `v5` checkout containing the three CSVs.
Summarize each series separately to keep hosts distinct.

```sh
for sample in profile-linux-a profile-linux-b profile-mac; do
  python3 -B "$bench/paired.py" "$bench/$sample.csv"
done
```

The archived CSVs preserve execution order and add revision and series
where needed. `public` means the five fields, `display` the display name and
`names` the deferred control. `matrix` covers the original JSON, ID-only
(`route=profile`) and orders requests. `orders` marks the separate repeat.
`pair` and `api` identify v5, `alpha` and `alphaapi` the alpha.2 controls.
