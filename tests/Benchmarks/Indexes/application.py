"""Measure read benefits and write costs of fixed, reviewed CLI suggestions on private MySQL."""
import argparse
from contextlib import ExitStack
import csv
import json
from math import ceil
import os
from pathlib import Path
import secrets
from statistics import median
import subprocess
import sys

from run import server
from workload import DIGESTS

HERE = Path(__file__).resolve().parent
SCHEMAS = ('baseline', 'candidate')
KEYS = {
    'orders': ('recent_orders', 'tenant_id,status,created_at'),
    'payments': ('buyer_history', 'buyer_id,state,cents'),
    'log_events': ('pair_logs_recent', 'event_name,created_at'),
    'user_passkeys': ('pair_passkeys_recent', 'user_id,revoked_at,created_at')
}


def prepare(sql):
    """Populate identical schemas and grant a separate CLI account read-only access."""
    password = secrets.token_hex(18)
    sql(f"CREATE USER 'reader'@'localhost' IDENTIFIED BY '{password}';"
        f"GRANT SELECT (SCHEMA_NAME,DIGEST_TEXT,COUNT_STAR,SUM_ERRORS,SUM_ROWS_EXAMINED,"
        f"SUM_ROWS_SENT,SUM_NO_INDEX_USED,SUM_SORT_ROWS,SUM_TIMER_WAIT) ON {DIGESTS} TO 'reader'@'localhost';")
    for schema in SCHEMAS:
        sql(f"CREATE DATABASE {schema} CHARACTER SET utf8mb4; USE {schema};"
            f"GRANT SELECT ON {schema}.* TO 'reader'@'localhost';\n"
            + (HERE/'schema.sql').read_text() + '\n' + (HERE/'application.sql').read_text()
            + '\nANALYZE TABLE '+','.join(KEYS)+';')
    return password


def diagnose(binary, socket, password, schema, covering):
    """Keep the CLI on a separate read-only connection for every snapshot."""
    (socket.parent/'.env').write_text(f"DB_HOST=localhost;unix_socket={socket}\nDB_NAME={schema}\n"
                                      f"DB_USER=reader\nDB_PASS={password}\n")
    extra = ['--table=orders', '--covering'] if covering else []
    proc = subprocess.run(['php', str(binary), 'db:indexes', '--path='+str(socket.parent),
                           '--workload', '--explain', '--json', '--check', *extra], text=True, capture_output=True,
                          env={k: v for k, v in os.environ.items() if not k.startswith('DB_')})
    if proc.returncode not in (0, 2) or password in proc.stdout+proc.stderr:
        raise RuntimeError('Workload CLI failed')
    report = json.loads(proc.stdout)
    if report['up'] or report['down'] or proc.returncode != (2 if report['workload']['suggestions'] else 0):
        raise RuntimeError('Unexpected migration or exit status')
    return report['workload']


def review(binary, socket, password, schema, indexed, covering=False):
    """Check the missing keys, priorities, cost estimates and plans before timing writes."""
    report = diagnose(binary, socket, password, schema, covering)
    keys = sorted((s['table'], s['key']) for s in report['suggestions'])
    expected = [('orders', 'tenant_id,status,created_at,cents')] if covering else sorted(
        (table, key) for table, (_, key) in KEYS.items())
    if indexed:
        expected = []
    if keys != expected or report['matched'] != (1 if covering else 5):
        raise RuntimeError(f"Unexpected CLI advice {keys}, matched {report['matched']}")
    plans = report['plans']
    if len(plans) != report['matched'] or not all(p['synthetic'] for p in plans):
        raise RuntimeError('Missing synthetic plan evidence')
    for item in report['suggestions']:
        if not any(p['id'] in item['planIds'] and p['status'] == 'estimated' for p in plans):
            raise RuntimeError('Missing plan for a suggested key')
        if not item['size'] or not item['size']['estimatedBytes'] or item['keyRows'] is not None:
            raise RuntimeError('Missing sizing metadata or invented row count')
        if item['table'] == 'user_passkeys' and (item['priority'] != 'low' or 'small-result' not in item['warnings']):
            raise RuntimeError('Small passkey lookup should be low priority')
        if item['avgExamined'] >= 100 and item['priority'] != 'high':
            raise RuntimeError('Unexpected scan priority before write traffic')
        if covering and item['comparisons'][0]['lookup']['covered'] != (schema == 'baseline'):
            raise RuntimeError('Incorrect cost comparison with the shorter key')
    return report


def activity(binary, socket, sql, password, covering):
    """Revisit the baseline once write traffic exists, including warmups and the initial bulk load."""
    sql(f"GRANT SELECT (SUM_ROWS_AFFECTED) ON {DIGESTS} TO 'reader'@'localhost'")
    report = diagnose(binary, socket, password, 'baseline', covering)
    items = {s['table']: s for s in report['suggestions']}
    orders = items['orders']
    if not orders['keyRows'] or orders['keyWrites'] >= orders['activity']['writes']:
        raise RuntimeError('Missing or unrelated order updates charged to key')
    if covering:
        comparison = orders['comparisons'][0]
        if (comparison['extraWrites'] != 234 or comparison['extraRows'] != 3501
                or comparison['preference'] != 'lookup'
                or not comparison['lookup']['covered'] or comparison['lookup']['additionalBytes']):
            raise RuntimeError('Unexpected projected amount maintenance')
    elif 'frequent-writes' not in items['log_events']['warnings']:
        raise RuntimeError('Missing event ingestion warning')
    return report


def identical(sql):
    """Verify all data, including committed writes, independently of secondary indexes."""
    checks = {}
    for schema in SCHEMAS:
        names = ','.join(f'{schema}.{table}' for table in [*KEYS, 'users', 'api_tokens', 'buyers'])
        checks[schema] = {line.split()[0].split('.')[1]: int(line.split()[1])
                          for line in sql('CHECKSUM TABLE '+names+' EXTENDED').splitlines()}
    if checks['baseline'] != checks['candidate']:
        raise RuntimeError('Different application rows')
    return checks['baseline']


def worker(socket, *args):
    """Pass only the temporary socket and fixture options to PHP."""
    return ['php', str(HERE/'traffic.php'), str(socket), *map(str, args)]


def measure(binary, covering):
    """Check both sides before DDL and after, then keep the real parameter plans and raw samples."""
    with server() as (socket, sql):
        password = prepare(sql)
        print('Fixtures ready', file=sys.stderr, flush=True)
        settings = ['version', 'innodb_flush_log_at_trx_commit', 'innodb_buffer_pool_size', 'innodb_page_size', 'log_bin']
        values = sql('SELECT VERSION(),@@innodb_flush_log_at_trx_commit,@@innodb_buffer_pool_size,'
                     '@@innodb_page_size,@@log_bin').strip().split('\t')
        result = {'server': dict(zip(settings, values))}
        result['initial'] = identical(sql)
        subprocess.run(worker(socket, 'discover'), check=True, stdout=subprocess.DEVNULL)
        result['before'] = review(binary, socket, password, 'candidate', False, covering)
        if covering:
            # Compare two alternatives directly. Neither schema has both indexes.
            sql('ALTER TABLE baseline.orders ADD INDEX recent_orders (tenant_id,status,created_at);'
                'ALTER TABLE candidate.orders ADD INDEX recent_cover (tenant_id,status,created_at,cents);'
                'ANALYZE TABLE baseline.orders,candidate.orders')
            result['indexBytes'] = {name: int(size) for name, size in (row.split() for row in sql(
                "SELECT database_name,stat_value*@@innodb_page_size FROM mysql.innodb_index_stats "
                "WHERE table_name='orders' AND stat_name='size' AND index_name IN ('recent_orders','recent_cover')"
            ).splitlines())}
            if set(result['indexBytes']) != set(SCHEMAS):
                raise RuntimeError('Missing covering index size')
            result['control'] = review(binary, socket, password, 'baseline', False, True)
            result['after'] = review(binary, socket, password, 'candidate', True, True)
            result.update(json.loads(subprocess.check_output(worker(socket, 'covering'))))
            result['final'] = identical(sql)
            if result['final'] != result['initial']:
                raise RuntimeError('Covering test changed the initial rows')
            result['traffic'] = activity(binary, socket, sql, password, True)
            return result
        # Never execute CLI output. Only these pre-reviewed keys are installed by the fixture administrator.
        sql('USE candidate; ALTER TABLE orders ADD INDEX recent_orders (tenant_id,status,created_at);'
            'ALTER TABLE payments ADD INDEX buyer_history (buyer_id,state,cents);\n'
            + (HERE/'candidates.sql').read_text())
        for schema in SCHEMAS:
            sql(f'USE {schema}; ANALYZE TABLE '+','.join(KEYS)+';')
        result['indexBytes'] = {t: int(n) for t, n in (line.split() for line in sql(
            "SELECT table_name,stat_value*@@innodb_page_size FROM mysql.innodb_index_stats "
            "WHERE database_name='candidate' AND stat_name='size' AND index_name IN ("
            + ','.join(f"'{k}'" for k, _ in KEYS.values()) + ')').splitlines())}
        if set(result['indexBytes']) != set(KEYS):
            raise RuntimeError('Missing physical key measurements')
        result['after'] = review(binary, socket, password, 'candidate', True)
        result['control'] = review(binary, socket, password, 'baseline', False)
        print('CLI verified before and after the reviewed indexes', file=sys.stderr, flush=True)
        result.update(json.loads(subprocess.check_output(worker(socket, 'measure'))))
        if identical(sql) != result['initial']:
            raise RuntimeError('Batch writes did not restore the initial rows')
        print('Paired reads and writes verified', file=sys.stderr, flush=True)
        result['mixes'] = concurrent(socket, sql)
        result['final'] = identical(sql)
        if result['final'] == result['initial']:
            raise RuntimeError('Concurrent writes missing')
        result['traffic'] = activity(binary, socket, sql, password, False)
        return result


def percentile(values, fraction):
    """Use nearest rank for p95 across complete per-operation samples."""
    return sorted(values)[ceil(len(values)*fraction)-1]


def batch(socket, schema, mix, round_number):
    """Start all clients at a barrier and exclude PHP startup and reporting from wall time."""
    with ExitStack() as stack:
        jobs = [stack.enter_context(subprocess.Popen(worker(socket, 'mixed', schema, mix, i, round_number),
                                                    stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True))
                for i in range(4)]
        if any(job.stdout.readline() != 'ready\n' for job in jobs):
            raise RuntimeError('Worker startup failed')
        for job in jobs:
            job.stdin.write("go\n")
            job.stdin.flush()
        samples = [json.loads(job.communicate(timeout=90)[0]) for job in jobs]
        if any(job.returncode for job in jobs):
            raise RuntimeError('Worker exit code')
    elapsed = (max(s['end'] for s in samples) - min(s['start'] for s in samples))/1e9
    times = {key: [us for s in samples for us in s['us'][key]] for key in ['read', 'write']}
    if len(times['write']) != (200 if mix == 'browse' else 1600) or sum(map(len, times.values())) != 2000:
        raise RuntimeError('Mixed operation counts do not match')
    return {'ops': 2000/elapsed, 'readP95': percentile(times['read'], .95),
            'writeP95': percentile(times['write'], .95), 'us': times}


def log_counters(sql, schema):
    """Track how new events change the cost of paging a different event type."""
    row = sql(f"""SELECT SUM(COUNT_STAR),SUM(SUM_ROWS_EXAMINED) FROM {DIGESTS}
        WHERE SCHEMA_NAME='{schema}' AND DIGEST_TEXT LIKE 'SELECT % FROM %log_events% WHERE %'""")
    return list(map(int, row.split()))


def concurrent(socket, sql):
    """Six paired passes per profile and one discarded warmup. Keep all timed samples."""
    runs = {}
    for mix in ['browse', 'ingest']:
        runs[mix] = {schema: [] for schema in SCHEMAS}
        for n in range(7):
            for schema in (SCHEMAS[::-1] if n % 2 else SCHEMAS):
                sample = batch(socket, schema, mix, n)
                # Sample the lookup alone after the barrier. Shared digest counters can lose concurrent updates.
                calls, scanned = log_counters(sql, schema)
                event = 'event42' if mix == 'browse' else 'request'
                sql(f"USE {schema}; SELECT id,created_at FROM log_events WHERE event_name='{event}' "
                    "ORDER BY created_at DESC LIMIT 20")
                after, examined = log_counters(sql, schema)
                if after - calls != 1:
                    raise RuntimeError(f'Unexpected log lookup count for {schema} {mix} {n}: {calls} to {after}')
                sample['logRows'] = examined - scanned
                if n:
                    runs[mix][schema].append(sample)
        print(mix+' verified', file=sys.stderr, flush=True)
    return runs


def summary(data):
    """Compare like-for-like units. A positive duration delta represents extra cost."""
    for kind in ['us', 'examined', 'single', 'writes', 'mixes']:
        for name, sides in data.get(kind, {}).items():
            metrics = ['ops', 'readP95', 'writeP95', 'logRows'] if kind == 'mixes' else ['p50', 'p95']
            for metric in metrics:
                if kind == 'examined' and metric == 'p95':
                    continue
                values = []
                for key in SCHEMAS:
                    samples = sides[key]
                    if kind == 'mixes':
                        samples = [item[metric] for item in samples]
                    values.append(percentile(samples, .95) if metric == 'p95' else median(samples))
                a, b = values
                yield [kind, name, metric, round(a, 3), round(b, 3), round(100*(b/a-1), 2) if a else '']


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--binary', type=Path, default=HERE/'../../../bin/pair')
    parser.add_argument('--covering', action='store_true', help='Compare narrow and covering order keys only')
    args = parser.parse_args()
    if not args.binary.is_file() or any(Path(f'application.{suffix}').exists() for suffix in ['csv', 'json']):
        parser.error('Choose an installed Pair binary and a fresh output directory')
    data = measure(args.binary.resolve(), args.covering)
    with open('application.json', 'x') as raw:
        json.dump(data, raw, separators=(',', ':'))
    with open('application.csv', 'x', newline='') as stream:
        writer = csv.writer(stream)
        writer.writerow(['kind', 'case', 'metric', 'baseline', 'candidate', 'change_pct'])
        writer.writerows(summary(data))


if __name__ == '__main__':
    main()
