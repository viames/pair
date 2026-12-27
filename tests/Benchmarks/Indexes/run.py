"""Run from an unprivileged shell. Only create databases on a fresh socket-only server."""
import argparse
import csv
import json
from pathlib import Path
from statistics import median
import subprocess
import tempfile
import time
from contextlib import contextmanager

HERE = Path(__file__).resolve().parent


@contextmanager
def server():
    with tempfile.TemporaryDirectory(dir='/tmp') as tmp:
        folder = Path(tmp).resolve()
        socket = folder / 'bench.sock'
        cmd = ['mysqld', '--no-defaults', '--datadir=' + str(folder/'data'),
               '--skip-networking', '--mysqlx=OFF', '--skip-log-bin', '--secure-file-priv=NULL',
               '--innodb-buffer-pool-size=512M', '--max-heap-table-size=128M']
        with open(folder/'mysql.log', 'w') as log:
            subprocess.run([*cmd, '--initialize-insecure'], check=True, stdout=log, stderr=log)
            proc = subprocess.Popen([*cmd, '--socket=' + str(socket), '--pid-file=' + str(folder/'bench.pid')],
                                    stdout=log, stderr=log)
            try:
                def sql(query):
                    return subprocess.check_output(['mysql', '--no-defaults', '--protocol=socket', '-uroot',
                                                    '--socket=' + str(socket), '-BN'], input=query, text=True)
                for _ in range(400):
                    if proc.poll() is not None:
                        raise RuntimeError('Temporary MySQL failed to start')
                    if socket.exists() and (folder/'bench.pid').exists():
                        break
                    time.sleep(.05)
                else:
                    raise TimeoutError('MySQL startup')
                yield socket, sql
            finally:
                proc.terminate()
                proc.wait(timeout=30)


def check_cli(socket, sql, binary, migration):
    """Prove parity with the reviewed template using an account with SELECT only."""
    sql("CREATE USER 'reader'@'localhost' IDENTIFIED BY 'fixture-only'; GRANT SELECT ON candidate.* TO 'reader'@'localhost';")
    (socket.parent/'.env').write_text(f"DB_HOST=localhost;unix_socket={socket}\nDB_NAME=candidate\nDB_USER=reader\nDB_PASS=fixture-only\n")

    def cli(*args, expected=0):
        proc = subprocess.run(['php', str(binary), 'db:indexes', '--path='+str(socket.parent), *args],
                              capture_output=True, text=True)
        if proc.returncode != expected:
            raise RuntimeError(f"Unexpected status {proc.returncode} {proc.stderr}")
        return proc.stdout

    report = json.loads(cli('--json', '--check', expected=2))
    if report['up'] != [s for s in migration.splitlines() if s.startswith('ALTER')]:
        raise RuntimeError("Review migration and command differences")
    if report['down'] != [s[8:] for s in migration.splitlines() if s.startswith('-- Undo ')]:
        raise RuntimeError("Review rollback differences")
    if cli('--sql').splitlines()[1:] != migration.splitlines()[2:]:
        raise RuntimeError('Unexpected SQL output')
    cli('--table=users', '--columns=email', '--check', expected=2)
    sql('USE candidate;\n'+migration)
    cli('--check')
    cli('--table=users', '--columns=email', '--check')
    sql('USE candidate;\n'+'\n'.join(report['down']))
    if json.loads(cli('--json'))['up'] != report['up']:
        raise RuntimeError('Rollback failed')
    print('CLI verified before, after and following rollback')


def benchmark():
    parser = argparse.ArgumentParser()
    parser.add_argument('--binary', type=Path, help='Also verify a Pair binary with read-only grants')
    parser.add_argument('--explore', action='store_true', help='Also try passkey and log indexes')
    args = parser.parse_args()
    migration = HERE/'20261227_pair_indexes.sql'
    if not migration.exists():
        migration = HERE.parents[2]/'migrations/optional'/migration.name
    ddl = migration.read_text()
    with server() as (socket, sql):
        for name in ['baseline', 'candidate']:
            schema = (HERE/'schema.sql').read_text()
            seed = (HERE/'seed.sql').read_text()
            sql(f'CREATE DATABASE {name} CHARACTER SET utf8mb4; USE {name};\n{schema}\n{seed}')
            if name == 'candidate':
                if args.binary:
                    check_cli(socket, sql, args.binary, ddl)
                sql('USE candidate;\n'+ddl)
                if args.explore:
                    sql('USE candidate;\n'+(HERE/'candidates.sql').read_text())
            tables = sql(f'SHOW TABLES FROM {name}').split()
            for table in tables:
                if table != 'sessions':
                    sql(f'ALTER TABLE {name}.{table} FORCE; ANALYZE TABLE {name}.{table}')
        data = json.loads(subprocess.check_output(['php', str(HERE/'measure.php'), str(socket)]))
    data['experimental'] = args.explore
    Path('indexes.json').write_text(json.dumps(data, indent=2))
    with open('indexes.csv', 'w') as f:
        writer = csv.writer(f)
        writer.writerow(['case', 'baseline_us', 'candidate_us', 'time_delta_percent'])
        for case, results in data['us'].items():
            old, new = (median(results[k]) for k in ['baseline', 'candidate'])
            writer.writerow([case, round(old, 2), round(new, 2), round(100*(new/old-1), 1)])


if __name__ == '__main__':
    benchmark()
