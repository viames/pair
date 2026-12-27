"""Verify the workload CLI and compare one observed query using only a private MySQL fixture."""
import argparse
import json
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
                                  capture_output=True, text=True)
            for secret in [password, 'private-value', 'sensitive_alias', 'other_schema', 'SELECT * FROM']:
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

        def counters():
            # Read counters in a separate connection with no default database.
            values = sql(f"""SELECT COUNT_STAR,SUM_TIMER_WAIT,SUM_ROWS_EXAMINED,SUM_ROWS_SENT FROM {DIGESTS}
                WHERE SCHEMA_NAME='shop' AND DIGEST_TEXT LIKE 'SELECT * FROM %sensitive_alias%'""")
            return list(map(int, values.split())) if values else [0]*4

        def measure():
            plan = sql("USE shop;\nEXPLAIN "+query).split('\t')
            warm = sql("USE shop;\n"+query)
            before = counters()
            result = sql("USE shop;\n"+(query+';\n')*100)
            calls, elapsed, examined, sent = [b-a for a,b in zip(before,counters())]
            if calls != 100 or sent != 2000 or result != warm * 100:
                raise RuntimeError('Unexpected result or digest count')
            return warm, dict(executions=calls, mean_us=round(elapsed/calls/1e6, 2),
                              rowsExamined=examined, rowsSent=sent, key=plan[6])

        previous, baseline = measure()
        flags = ['--workload', '--table=orders', '--json', '--check']
        before = json.loads(cli(*flags, expected=2))
        if before['up'] or before['down'] or len(before['findings']) != 1:
            raise RuntimeError('Scope or migration violation')
        candidate = before['workload']['suggestions'][0]
        if candidate['key'] != 'tenant_id,status,created_at' or candidate['executions'] != 101:
            raise RuntimeError('Incorrect workload advice')
        text = cli('--workload', '--table=invoices', '--check', expected=2)
        if 'tenant_id' not in text or '2 executions' not in text:
            raise RuntimeError('Expected UPDATE and DELETE observations')

        # Use fixed DDL chosen for the fixture. The CLI has no DDL privileges.
        sql("USE shop;\nALTER TABLE orders ADD INDEX recent (tenant_id,status,created_at); ANALYZE TABLE orders")
        current, indexed = measure()
        if previous != current or indexed['key'] != 'recent' or indexed['rowsExamined'] >= baseline['rowsExamined']:
            raise RuntimeError('Index not used or different results')
        after = json.loads(cli(*flags))
        if after['findings']:
            raise RuntimeError('Existing index recommended again')
        covering = json.loads(cli(*flags, '--covering', expected=2))
        if [x['key'] for x in covering['findings']] != ['user_id,id,cents']:
            raise RuntimeError('Missing covering option')
        sql("USE shop;\nALTER TABLE orders ADD INDEX owner_amount (user_id,id,cents)")
        cli(*flags, '--covering')
        return dict(version=sql('SELECT VERSION()').strip(), baseline=baseline, indexed=indexed,
                    before=before, after=after, covering=covering)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--binary', type=Path)
    args = parser.parse_args()
    print(json.dumps(verify(args.binary or Path(__file__).resolve().parents[3]/'bin/pair'), indent=2))
