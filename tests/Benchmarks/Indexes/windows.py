"""Verify read-only adjacent workload intervals on a disposable, socket-only MySQL server."""
import argparse
import json
import os
from pathlib import Path
import secrets
import stat
import subprocess

from run import server

DIGESTS = 'performance_schema.events_statements_summary_by_digest'


def measure(sql, cli):
    """Keep SQL and results constant while a fixture admin adds one suggested key between intervals."""
    page = "SELECT id FROM orders WHERE tenant_id=51 AND status='test' ORDER BY id LIMIT 20"
    update = "UPDATE orders SET status=IF(status='test','private-value','test') WHERE id=4"
    flags = ['--table=orders', '--explain']

    def batch():
        # The changed row is outside the result. Execute ten reads for every committed write.
        return sql('USE shop;\n' + ((page + ';\n') * 10 + update + ';\n') * 100)

    warm = sql('USE shop;\n' + page)
    cli('--snapshot=d.json', expected=2)
    baseline = batch()
    before = cli(*flags, '--since=d.json', '--snapshot=e.json', expected=2)
    if [s['key'] for s in before['suggestions']] != ['tenant_id,status,id']:
        raise RuntimeError('Unexpected page lookup')
    sql('USE shop; ALTER TABLE orders ADD INDEX page_key (tenant_id,status,id); ANALYZE TABLE orders')
    key = sql('USE shop; EXPLAIN FORMAT=TRADITIONAL ' + page).splitlines()[-1].split('\t')[6]
    indexed = batch()
    after = cli(*flags, '--since=e.json', '--compare=d.json')
    if (not warm or baseline != warm * 1000 or indexed != baseline or after['suggestions']
            or after['comparison']['previous'] != before['interval'] or after['comparison']['keys']
            or key != 'page_key' or after['plans'][0]['steps'][0]['key'] != key):
        raise RuntimeError('Page results, current schema or estimated plan mismatch')
    for window in (before, after):
        if (window['interval']['reads']['executions'] != 1000 or window['interval']['writes']['executions'] != 100
                or len(window['plans']) != 1 or window['plans'][0]['executions'] != 1000):
            raise RuntimeError('Unexpected traffic in controlled intervals')
    if after['interval']['reads']['examined'] >= before['interval']['reads']['examined']:
        raise RuntimeError('Page index did not reduce the scan')
    return dict(before=before, after=after, actualKey=key, rowsPerPage=len(warm.splitlines()))


def verify(binary):
    """Check independent counters, plans, file privacy and failure cases with a SELECT-only account."""
    with server() as (socket, sql):
        password = secrets.token_hex(18)
        folder = socket.parent
        config = folder / '.env'
        config.write_text(f"DB_HOST=localhost;unix_socket={socket}\nDB_NAME=shop\nDB_USER=reader\nDB_PASS={password}\n")
        private = [password, 'private-value', 'sensitive_alias', 'SELECT id FROM', 'secret_column']

        def cli(*flags, expected=0, message='', text=False):
            args = ['php', str(binary), 'db:indexes', '--workload', '--check', *flags]
            proc = subprocess.run(args if text else args + ['--json'], cwd=folder, capture_output=True, text=True,
                                  env={k: v for k, v in os.environ.items() if not k.startswith('DB_')})
            if any(value in proc.stdout + proc.stderr for value in private):
                raise RuntimeError('Diagnostic disclosure')
            if proc.returncode != expected or message not in proc.stderr:
                raise RuntimeError(f"Unexpected CLI status {proc.returncode} for {flags}: {proc.stderr}")
            if expected == 1 or text:
                return proc.stdout
            data = json.loads(proc.stdout)
            if data['up'] or data['down'] or bool(data['findings']) != (expected == 2):
                raise RuntimeError('Unexpected migration or check status')
            return data['workload']

        def snapshot(name):
            path = folder / name
            raw = path.read_text()
            if stat.S_IMODE(path.stat().st_mode) != 0o600 or any(
                    token in raw for token in [*private, 'shop', 'orders', 'tenant_id', 'SELECT', 'UPDATE', 'INSERT']):
                raise RuntimeError('Snapshot leaked metadata or had unsafe permissions')
            if set(json.loads(raw)) != {'version', 'time', 'source', 'counts'}:
                raise RuntimeError('Unexpected snapshot fields')
            return raw

        sql(f"""CREATE DATABASE shop;
            CREATE USER 'reader'@'localhost' IDENTIFIED BY '{password}';
            GRANT SELECT ON shop.* TO 'reader'@'localhost';
            GRANT SELECT (SCHEMA_NAME,DIGEST_TEXT,COUNT_STAR,SUM_ERRORS,SUM_ROWS_EXAMINED,
                SUM_ROWS_SENT,SUM_NO_INDEX_USED,SUM_SORT_ROWS,SUM_TIMER_WAIT)
                ON {DIGESTS} TO 'reader'@'localhost';
            USE shop;
            CREATE TABLE orders (id INT PRIMARY KEY, tenant_id INT, user_id INT, status VARCHAR(32),
                cents INT, secret_column TEXT) ENGINE=InnoDB;
            CREATE TABLE invoices (id INT PRIMARY KEY, tenant_id INT);
        """)
        cli('--snapshot=denied.json', expected=1, message='DIGEST and FIRST_SEEN')
        sql(f"GRANT SELECT (DIGEST,FIRST_SEEN) ON {DIGESTS} TO 'reader'@'localhost'")
        empty = cli('--snapshot=empty.json')
        if empty['observed'] or json.loads(snapshot('empty.json'))['counts']:
            raise RuntimeError('Expected an empty first boundary')
        query = ("SELECT sensitive_alias.id FROM orders sensitive_alias WHERE sensitive_alias.tenant_id=3 "
                 "UNION ALL SELECT id FROM orders WHERE tenant_id=5 "
                 "UNION DISTINCT SELECT id FROM orders WHERE status='private-value' LIMIT 20;\n")
        sql("""USE shop;
            INSERT INTO orders WITH RECURSIVE seq(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM seq WHERE n<1000)
                SELECT n, MOD(n,100), MOD(n,50), IF(MOD(n,3)=0,'private-value','test'),n*100,NULL FROM seq;
            ANALYZE TABLE orders;
        """ + query * 40)
        unknown = cli('--since=empty.json', '--snapshot=partial.json', expected=2)
        if any(s['keyRows'] is not None for s in unknown['suggestions']):
            raise RuntimeError('Missing affected-row grant must remain unknown')
        sql(f"GRANT SELECT (SUM_ROWS_AFFECTED) ON {DIGESTS} TO 'reader'@'localhost'")
        cli('--since=partial.json', expected=1, message='new snapshot series')
        cli('--snapshot=a.json', expected=2)
        initial = snapshot('a.json')
        cli('--snapshot=a.json', expected=1, message='new writable')
        if snapshot('a.json') != initial:
            raise RuntimeError('Existing snapshot changed')

        # The previous 40 calls and the bulk load must not influence the first interval.
        sql('USE shop;\n' + query * 30 + 'SELECT id FROM orders WHERE cents=100;\n' * 3
            + 'UPDATE orders SET cents=cents+1 WHERE id=1;\n' * 3
            + "INSERT INTO orders VALUES (1001,4,8,'test',1,NULL);")
        flags = ['--table=orders', '--explain', '--covering']
        first = cli(*flags, '--since=a.json', '--snapshot=b.json', expected=2)
        snapshot('b.json')
        hints = {s['key']: s for s in first['suggestions']}
        if (set(hints) != {'tenant_id', 'status', 'cents'} or hints['tenant_id']['executions'] != 30
                or hints['tenant_id']['activity']['select'] != 33 or hints['tenant_id']['keyWrites'] != 1
                or hints['cents']['keyWrites'] != 4 or hints['cents']['keyRows'] != 4
                or first['interval']['reads']['executions'] != 33 or first['interval']['writes']['executions'] != 4):
            raise RuntimeError(f'Unexpected first interval: {hints}')
        if len(first['plans']) != 2 or any(p['status'] != 'estimated' for p in first['plans']):
            raise RuntimeError('Missing UNION or lookup plan')
        union = next(p for p in first['plans'] if p['executions'] == 30)
        if len(union['steps']) != 3 or hints['tenant_id']['planIds'] != [union['id']]:
            raise RuntimeError('Expected one three-arm plan with no double counting')

        sql('USE shop;\n' + query * 6 + 'SELECT id FROM orders WHERE user_id=7;\n' * 2
            + 'SELECT id FROM invoices WHERE tenant_id=7;\n'
            + "UPDATE orders SET status=IF(status='test','private-value','test') WHERE id=1;\n" * 15
            + "INSERT INTO orders VALUES (1002,4,8,'test',1,NULL),(1003,4,8,'test',1,NULL);"
            + "REPLACE INTO orders VALUES (1004,4,8,'test',1,NULL);DELETE FROM orders WHERE id=1001;")
        compare = [*flags, '--since=b.json', '--compare=a.json']
        second = cli(*compare, '--snapshot=c.json', expected=2)
        snapshot('c.json')
        hints = {s['key']: s for s in second['suggestions']}
        diff = second['comparison']
        trend = {s['key']: s for s in diff['keys']}
        if (first['interval'] != diff['previous'] or second['interval']['reads']['executions'] != 9
                or second['interval']['writes']['executions'] != 18 or set(hints) != {'tenant_id', 'status', 'user_id'}
                or second['coverage']['outsideTable']['executions'] != 1
                or hints['tenant_id']['activity']['select'] != 8 or hints['tenant_id']['keyWrites'] != 3
                or hints['tenant_id']['keyRows'] != 4 or hints['status']['keyWrites'] != 18
                or hints['status']['keyRows'] != 19 or trend['status']['previous']['executions'] != 30
                or trend['status']['current']['executions'] != 6 or trend['cents']['current'] is not None
                or trend['user_id']['previous'] is not None):
            raise RuntimeError('Interval counters, table scope or candidate comparison mismatch')
        for kind in ['reads', 'writes']:
            rate = second['interval'][kind]['executions'] / second['interval']['seconds']
            if abs(diff['change'][kind]['perSecond'] - (rate - first['interval'][kind]['perSecond'])) > .000002:
                raise RuntimeError('Incorrect normalized rate')
        view = cli(*compare, expected=2, text=True)
        if any(label not in view for label in ('Previous schema interval', 'Current schema interval', 'orders(status)')):
            raise RuntimeError('Missing human-readable comparison')
        idle = cli(*flags, '--since=c.json', '--compare=b.json')
        if (idle['observed'] or idle['plans'] or idle['interval']['reads']['avgMs'] is not None
                or idle['comparison']['change']['writes']['avgMs'] is not None
                or idle['comparison']['previous'] != second['interval']):
            raise RuntimeError('Idle window affected by diagnostics or earlier findings')
        cli('--since=a.json', '--compare=b.json', expected=1, message='incompatible')
        experiment = measure(sql, cli)
        # Only the disposable fixture administrator resets counters, after the measurement.
        sql(f'TRUNCATE TABLE {DIGESTS}; USE shop;\n' + query * 80)
        cli('--since=c.json', '--snapshot=invalid.json', expected=1, message='new snapshot series')
        if (folder / 'invalid.json').exists() or (folder / 'denied.json').exists():
            raise RuntimeError('Failed run saved a snapshot')
        return dict(version=sql('SELECT VERSION()').strip(), first=first, second=second, idle=idle, experiment=experiment)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--binary', type=Path, required=True)
    print(json.dumps(verify(parser.parse_args().binary.resolve()), indent=2))
