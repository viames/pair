"""Verify workload advice and estimated plans against actual reads on a private MySQL fixture."""
import argparse
import json
import os
from pathlib import Path
import secrets
import subprocess

from run import server

DIGESTS = 'performance_schema.events_statements_summary_by_digest'


def verify(binary):
    with server() as (socket, sql):
        password = secrets.token_hex(18)
        config = socket.parent/'.env'
        config.write_text(f"DB_HOST=localhost;unix_socket={socket}\nDB_NAME=shop\nDB_USER=reader\nDB_PASS={password}\n")

        def cli(*flags, expected=0, message=""):
            proc = subprocess.run(['php', str(binary), 'db:indexes', '--path='+str(socket.parent), *flags],
                                  capture_output=True, text=True,
                                  env={k: v for k, v in os.environ.items() if not k.startswith('DB_')})
            for secret in [password, 'private-value', 'sensitive_alias', 'other_schema', 'SELECT * FROM', 'secret_buyer']:
                if secret in proc.stdout + proc.stderr:
                    raise RuntimeError('Unexpected disclosure')
            if proc.returncode != expected or message not in proc.stderr:
                raise RuntimeError(f"Unexpected CLI response (status {proc.returncode})")
            return proc.stdout

        sql(f"""
            CREATE DATABASE shop CHARACTER SET utf8mb4;
            CREATE DATABASE other_schema;
            CREATE USER 'reader'@'localhost' IDENTIFIED BY '{password}';
            GRANT SELECT ON shop.* TO 'reader'@'localhost';
            USE shop;
            CREATE TABLE orders (id INT PRIMARY KEY, tenant_id INT, user_id INT, status VARCHAR(32),
                created_at DATETIME, cents INT, INDEX owner (user_id,id)) ENGINE=InnoDB;
            CREATE TABLE invoices (id INT PRIMARY KEY, tenant_id INT, cents INT);
            CREATE TABLE other_schema.orders LIKE orders;
        """)
        cli('--workload', expected=1, message='Cannot read Performance Schema')
        # Deliberately exclude QUERY_SAMPLE_TEXT and all application write privileges.
        sql(f"GRANT SELECT (SCHEMA_NAME, DIGEST_TEXT, COUNT_STAR, SUM_ERRORS, SUM_ROWS_EXAMINED, "
            f"SUM_ROWS_SENT, SUM_NO_INDEX_USED, SUM_SORT_ROWS, SUM_TIMER_WAIT) ON {DIGESTS} TO 'reader'@'localhost'")
        cli('--workload', expected=1, message='No eligible digests')
        sql("""
            USE shop;
            INSERT INTO orders WITH RECURSIVE seq(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM seq WHERE n<1000)
            SELECT n, MOD(n,100), MOD(n,50), IF(MOD(n,3)=0,'private-value','test'),
                TIMESTAMPADD(SECOND,n,'2026-01-01'),n*100
            FROM (SELECT a.n+(b.n-1)*1000 AS n FROM seq a CROSS JOIN seq b WHERE b.n<=20) d;
            ANALYZE TABLE orders;
            INSERT INTO invoices VALUES (1,1,100);
            UPDATE invoices SET cents=200 WHERE tenant_id=1;
            DELETE FROM invoices WHERE tenant_id=42;
            SELECT id,cents FROM orders WHERE user_id=2 ORDER BY id LIMIT 20;
            SELECT id FROM orders WHERE user_id=2 OR cents=400;
            SELECT id FROM other_schema.orders WHERE cents=400;
            USE other_schema;
            SELECT id FROM orders WHERE cents=400;
        """)
        query = ("SELECT * FROM orders AS sensitive_alias WHERE sensitive_alias.tenant_id=5 "
                 "AND sensitive_alias.status='private-value' ORDER BY sensitive_alias.created_at DESC LIMIT 20")

        def counters(alias):
            # Read counters in a separate connection with no default database.
            values = sql(f"""SELECT COUNT_STAR,SUM_TIMER_WAIT,SUM_ROWS_EXAMINED,SUM_ROWS_SENT FROM {DIGESTS}
                WHERE SCHEMA_NAME='shop' AND DIGEST_TEXT LIKE 'SELECT % FROM %{alias}%'""")
            return list(map(int, values.split())) if values else [0]*4

        def measure(query, alias):
            plan = sql("USE shop;\nEXPLAIN FORMAT=TRADITIONAL "+query).splitlines()[-1].split('\t')
            warm = sql("USE shop;\n"+query)
            before = counters(alias)
            result = sql("USE shop;\n"+(query+';\n')*100)
            calls, elapsed, examined, sent = [b-a for a,b in zip(before,counters(alias))]
            if calls != 100 or sent != 2000 or result != warm * 100:
                raise RuntimeError('Unexpected result or digest count')
            return warm, dict(executions=calls, mean_us=round(elapsed/calls/1e6, 2),
                              rowsExamined=examined, rowsSent=sent, key=plan[6])

        previous, baseline = measure(query, 'sensitive_alias')
        flags = ['--workload', '--table=orders', '--json', '--check']
        before = json.loads(cli(*flags, expected=2))
        if before['up'] or before['down'] or len(before['findings']) != 1 or 'plans' in before['workload']:
            raise RuntimeError('Scope or migration violation')
        candidate = before['workload']['suggestions'][0]
        if candidate['key'] != 'tenant_id,status,created_at' or candidate['executions'] != 101:
            raise RuntimeError('Incorrect workload advice')
        if (candidate['priority'] != 'high' or candidate['activity']['insert'] != 1
                or candidate['keyRows'] is not None or not candidate['size']['estimatedBytes']):
            raise RuntimeError('Incorrect priority, size or restricted digest fallback')
        text = cli('--workload', '--table=invoices', '--check', expected=2)
        if 'tenant_id' not in text or '2 executions' not in text:
            raise RuntimeError('Expected UPDATE and DELETE observations')
        if json.loads(cli('--workload', '--table=invoices', '--explain', '--json'))['workload']['plans']:
            raise RuntimeError('Write digests should not generate probes')

        # Use fixed DDL chosen for the fixture. The CLI has no DDL privileges.
        sql("USE shop;\nALTER TABLE orders ADD INDEX recent (tenant_id,status,created_at); ANALYZE TABLE orders")
        current, indexed = measure(query, 'sensitive_alias')
        if previous != current or indexed['key'] != 'recent' or indexed['rowsExamined'] >= baseline['rowsExamined']:
            raise RuntimeError('Index not used or different results')
        after = json.loads(cli(*flags))
        if after['findings']:
            raise RuntimeError('Existing index recommended again')
        covering = json.loads(cli(*flags, '--covering', expected=2))
        if [x['key'] for x in covering['findings']] != ['user_id,id,cents']:
            raise RuntimeError('Missing covering option')
        comparison = covering['workload']['suggestions'][0]['comparisons'][0]
        if not comparison['lookup']['covered'] or comparison['lookup']['additionalBytes'] != 0:
            raise RuntimeError('Charging for an existing lookup')
        sql("USE shop;\nALTER TABLE orders ADD INDEX owner_amount (user_id,id,cents)")
        cli(*flags, '--covering')

        # A second workload joins a constant parent to 20,000 child rows, with a child-side ON filter.
        sql("""
            USE shop;
            CREATE TABLE buyers (id INT PRIMARY KEY);
            INSERT INTO buyers SELECT id FROM orders WHERE id <= 100;
            CREATE TABLE purchases (id INT PRIMARY KEY, buyer_id INT, state INT, cents INT) ENGINE=InnoDB;
            INSERT INTO purchases SELECT id, MOD(id,100)+1, MOD(id,3), cents FROM orders;
            ANALYZE TABLE buyers, purchases;
        """)
        joined = ("SELECT secret_buyer.id, p.id, p.cents FROM buyers AS secret_buyer "
                  "LEFT JOIN purchases p ON p.buyer_id=secret_buyer.id AND p.state=1 "
                  "WHERE secret_buyer.id=1 ORDER BY p.cents DESC LIMIT 20")
        rows, slow = measure(joined, 'secret_buyer')
        flags = ['--workload', '--table=purchases', '--json', '--explain', '--check']
        advice = json.loads(cli(*flags, expected=2))
        shapes = advice['workload']
        if advice['up'] or advice['down'] or len(shapes['suggestions']) != 1 or len(shapes['plans']) != 1:
            raise RuntimeError('Unexpected JOIN advice or plan count')
        item = shapes['suggestions'][0]
        plan = shapes['plans'][0]
        if (item['table'] != 'purchases' or item['key'] != 'buyer_id,state,cents' or item['executions'] != 101
                or item['planIds'] != [plan['id']] or plan['status'] != 'estimated'
                or [s['table'] for s in plan['steps']] != ['purchases'] or plan['steps'][0]['key'] is not None):
            raise RuntimeError('Wrong JOIN suggestion or EXPLAIN estimate')
        text = cli('--workload', '--table=purchases', '--explain')
        if 'synthetic' not in text or 'Plan 1 estimated' not in text or 'key=none' not in text:
            raise RuntimeError('Missing human-readable plan')
        full = json.loads(cli('--workload', '--explain', '--json'))['workload']
        if not any([s['table'] for s in p['steps']] == ['buyers', 'purchases'] for p in full['plans']):
            raise RuntimeError('Missing full JOIN plan')
        if counters('secret_buyer')[0] != 101:
            raise RuntimeError('Original statement replayed')
        sql("USE shop; ALTER TABLE purchases ADD INDEX by_buyer (buyer_id,state,cents); ANALYZE TABLE purchases")
        same, fast = measure(joined, 'secret_buyer')
        improved = json.loads(cli(*flags))
        new_plan = improved['workload']['plans'][0]
        if (rows != same or fast['key'] != 'by_buyer' or fast['rowsExamined'] >= slow['rowsExamined']
                or not plan['synthetic'] or plan['shape'] != new_plan['shape']
                or improved['findings'] or improved['workload']['plans'][0]['steps'][0]['key'] != fast['key']):
            raise RuntimeError('JOIN results, plan or index coverage mismatch')
        join = dict(baseline=slow, indexed=fast, before=advice, after=improved)

        # Distinct aliases create distinct observed digests. Probe at most 20, keep all observations.
        sql("USE shop;\n"+''.join(f"SELECT b{i}.id FROM buyers b{i} WHERE b{i}.id=1;\n" for i in range(24)))
        capped = json.loads(cli('--workload', '--table=buyers', '--explain', '--json'))['workload']
        if len(capped['plans']) != 20 or capped['omittedPlans'] < 4 or capped['matched'] < 24:
            raise RuntimeError('Plan budget or observation mismatch')
        # Add just the optional aggregate grant. The application tables remain read-only for the CLI.
        sql(f"""
            GRANT SELECT (SUM_ROWS_AFFECTED) ON {DIGESTS} TO 'reader'@'localhost';
            USE shop;
            CREATE TABLE quotes (id INT PRIMARY KEY, tenant_id INT, created_at DATETIME, cents INT, note INT);
            INSERT INTO quotes SELECT id,tenant_id,created_at,cents,0 FROM orders WHERE id <= 5000;
            ANALYZE TABLE quotes;
        """)
        query = 'SELECT id,cents FROM quotes WHERE tenant_id=5 ORDER BY created_at DESC LIMIT 20;\n'
        sql('USE shop;\n'+query*20)
        flags = ['--workload', '--table=quotes', '--covering', '--check']

        def quote():
            item, = json.loads(cli(*flags, '--json', expected=2))['workload']['suggestions']
            return item

        initial = quote()
        if initial['priority'] != 'high' or initial['comparisons'][0]['preference'] != 'test-covering':
            raise RuntimeError('Missing initial covering alternative')
        sql('USE shop;\n'+'UPDATE quotes SET note=note+1 WHERE id BETWEEN 1 AND 100;\n'*25)
        unrelated = quote()
        if ('frequent-updates' not in unrelated['warnings'] or unrelated['keyWrites'] != 1
                or unrelated['keyRows'] != 5000 or unrelated['priority'] != 'high'):
            raise RuntimeError('Unrelated updates charged to key')
        sql('USE shop;\n'+'UPDATE quotes SET cents=cents+1 WHERE id BETWEEN 1 AND 100;\n'*25)
        changed = quote()
        alt = changed['comparisons'][0]
        if (changed['priority'] != 'medium' or changed['keyWrites'] != 26 or changed['keyRows'] != 7500
                or changed['activity']['affectedRows'] != 10000 or 'frequent-key-writes' not in changed['warnings']
                or alt['extraRows'] != 2500 or alt['extraWrites'] != 25 or alt['preference'] != 'lookup'):
            raise RuntimeError('Projected updates or affected row counts do not match')
        text = cli(*flags, expected=2)
        if any(s not in text for s in ['Estimated space', 'frequent-updates', '25 more updates', '2500 rows', '[lookup]']):
            raise RuntimeError('Missing human-readable comparison')
        traffic = dict(initial=initial, unrelated=unrelated, changed=changed, text=text)
        # Visibility of filter columns does not imply SELECT permission on the full projection.
        sql("""
            REVOKE SELECT ON shop.* FROM 'reader'@'localhost';
            GRANT SELECT (tenant_id,status,created_at) ON shop.orders TO 'reader'@'localhost';
        """)
        denied = json.loads(cli('--workload', '--table=orders', '--explain', '--json'))['workload']
        if not any(p['status'] == 'unavailable' and not p['steps'] for p in denied['plans']):
            raise RuntimeError('Missing redacted failure for restricted EXPLAIN')
        return dict(version=sql('SELECT VERSION()').strip(), baseline=baseline, indexed=indexed,
                    before=before, after=after, covering=covering, join=join, traffic=traffic)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--binary', type=Path)
    args = parser.parse_args()
    print(json.dumps(verify(args.binary or Path(__file__).resolve().parents[3]/'bin/pair'), indent=2))
