"""Summarize paired six-second samples, keeping hosts and revisions separate."""
import argparse
import csv
import math
from collections import defaultdict
from pathlib import Path
from statistics import median

APPS = ('pair', 'api', 'slim', 'alpha', 'alphaapi')
SQL = {'orders': 3, 'profile': 2, 'json': 0}


def samples(files, orders_only=False, profile_cost=False):
    """Keep one complete set of five matched rounds per case. Never average rates across hosts."""
    groups = defaultdict(dict)
    hosts = {}
    for path in files:
        with path.open(newline='') as stream:
            for row in csv.DictReader(stream):
                series = row.get('series', 'names' if profile_cost else 'orders' if orders_only else 'matrix')
                if series not in ('matrix', 'orders', 'names', 'display', 'public', 'configured') or (series != 'matrix' and row['route'] != 'orders'):
                    raise ValueError(f'Unexpected series in {path}')
                key = (row.get('revision', 'checkout'), series, int(row['clients']), row['route'])
                app, number = row['app'], int(row['round'])
                host = (row['os'], row['php'], row['workers'])
                if host != hosts.setdefault(key[:3], host):
                    raise ValueError(f'Mismatched runtime in {key}')
                if not 5.9 <= float(row['seconds']) < 7 or int(row['responses']) < 2:
                    raise ValueError(f'Expected a complete six-second window in {key}')
                if (app, number) in groups[key]:
                    raise ValueError(f'Duplicate sample in {key}')
                expected = SQL[key[3]] + int(series == 'names' and app in ('pair', 'api'))
                if int(row['sql']) != expected or int(row['workers']) != 4:
                    raise ValueError(f'Unexpected workload in {key}')
                if not 0 < float(row['p50_us']) <= float(row['p95_us']) <= float(row['p99_us']) < math.inf:
                    raise ValueError(f'Unexpected latency in {key}')
                rate = int(row['responses']) / float(row['seconds'])
                if int(row['responses']) % 2 or not math.isclose(rate, float(row['rps']), abs_tol=0.1):
                    raise ValueError(f'Unexpected response count in {key}')
                if app == 'api' and not 0 < int(row['vendor_bytes']) < 900 * 1024:
                    raise ValueError(f'Unexpected API size in {key}')
                groups[key][app, number] = row
    if not groups:
        raise ValueError('No samples')
    for revision, series, clients in hosts:
        routes = SQL if series == 'matrix' else ('orders',)
        if any((revision, series, clients, route) not in groups for route in routes):
            raise ValueError(f'Missing workload for {revision} at {clients} clients')
    return groups


def summarize(group, p99=False):
    """Return medians and paired wins. Higher throughput and lower latency win. Ties never count."""
    rounds = range(1, 6)
    if set(group) != {(app, i) for app in APPS for i in rounds}:
        raise ValueError('Expected five complete rounds including both alpha.2 controls')
    # Row order within a case records execution order. Each app must occupy each position once.
    if len({(app, i % len(APPS)) for i, (app, _) in enumerate(group)}) != len(group):
        raise ValueError('Unbalanced execution order')
    baseline = [float(group['slim', i]['rps']) for i in rounds]
    if p99:
        reference = [float(group['slim', i]['p99_us']) for i in rounds]
    for app in APPS:
        rows = [group[app, i] for i in rounds]
        rates = [float(row['rps']) for row in rows]
        wins = sum(r > other for r, other in zip(rates, baseline))
        times = [median(float(row[k]) for row in rows) / 1000 for k in ('p50_us', 'p95_us', 'p99_us')]
        result = [app, f'{median(rates):.2f}', f'{100 * (median(rates) / median(baseline) - 1):+.2f}',
                  wins if app != 'slim' else '-', *(f'{t:.3f}' for t in times), sum(int(row['responses']) for row in rows)]
        if p99:
            # Compare unrounded window percentiles. Pair rounds by number, independent of execution order.
            tails = [float(row['p99_us']) for row in rows]
            faster = sum(t < s for t, s in zip(tails, reference))
            result.extend([f'{100 * (median(tails) / median(reference) - 1):+.2f}', faster if app != 'slim' else '-'])
        yield result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('files', nargs='*', type=Path, default=[Path(__file__).with_name('paired.csv')])
    parser.add_argument('--p99', action='store_true', help='Append p99 vs Slim (negative is faster) and lower-p99 rounds')
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument('--orders-only', action='store_true', help='Read fresh orders-only files')
    mode.add_argument('--profile-cost', action='store_true', help='Read the separate orders-with-names measurement')
    args = parser.parse_args()
    groups = samples(args.files, args.orders_only, args.profile_cost)
    header = 'revision\tseries\tclients\troute\tapp\trps\tvs_slim_pct\twins\tp50_ms\tp95_ms\tp99_ms\tresponses'
    print(header + ('\tp99_vs_slim_pct\tp99_wins' if args.p99 else ''))
    for key in sorted(groups):
        for result in summarize(groups[key], p99=args.p99):
            print(*key, *result, sep='\t')


if __name__ == '__main__':
    main()
