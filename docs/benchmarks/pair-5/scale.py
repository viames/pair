"""Repeat the HTTP comparison against Slim with the current Pair checkout."""
import argparse
import csv
import hashlib
import json
import math
import os
from pathlib import Path
import platform
import random
import subprocess
import sys
import tempfile
import zipfile

HERE = Path(__file__).resolve().parent
PROJECT = HERE.parents[2]
APPS = {'pair': 'Pair 5', 'api': 'Pair 5 API', 'slim': 'Slim 4.16.3'}


def execute(*command, cwd=PROJECT):
    """Stop on any build failure. Never inherit a project-specific Composer repository."""
    subprocess.run(command, cwd=cwd, check=True)


def install_alpha(work):
    """Install the published controls from Packagist. Refuse a different version or source."""
    pins = {
        'alpha': ('viames/pair', 'a4bfb09648b7e6557818d75dd330ae53a340023e'),
        'alphaapi': ('viames/pair-api', 'acada309a4a0439964d20b2c77a779e76f235b39'),
    }
    for app, (name, ref) in pins.items():
        dest = work / 'current' / app
        dest.mkdir()
        (dest / 'composer.json').write_text(json.dumps({'require': {name: '5.0.0-alpha.2'}}))
        execute('composer', 'update', '--no-dev', '--no-progress', '--no-plugins', '--no-scripts',
                '--prefer-dist', '--optimize-autoloader', '--no-interaction', '--no-audit', cwd=dest)
        packages = json.loads((dest / 'composer.lock').read_text())['packages']
        if [(p['name'], p['version'], p['source']['reference']) for p in packages] != [(name, '5.0.0-alpha.2', ref)]:
            raise RuntimeError('Unexpected reference build')
    return pins


def prepare(work, with_alpha=False):
    """Reuse the pinned fixtures and client, rebuilding only Pair in disposable storage."""
    with zipfile.ZipFile(HERE / 'pair-5-http.zip') as archive:
        archive.extractall(work)
    for line in (work / 'SHA256SUMS').read_text().splitlines():
        checksum, name = line.split(None, 1)
        if hashlib.sha256((work / name).read_bytes()).hexdigest() != checksum:
            raise RuntimeError('Fixture checksum mismatch')
    apps = dict(APPS)
    if with_alpha:
        apps.update({app: name + ' 5.0.0-alpha.2' for app, (name, _) in install_alpha(work).items()})
    (work / 'releases.json').write_text(json.dumps(apps))
    archives = work / 'archives'
    for name in ['pair', 'pair-api']:
        (archives / (name + '.zip')).unlink()
    execute('composer', '--no-plugins', 'archive', '--format=zip', '--dir=' + str(archives), '--file=pair')
    execute('php', 'scripts/package-api.php', archives/'pair.zip', archives/'pair-api.zip', '5.0.0-dev')
    for app, folder in [('pair', 'pair'), ('api', 'pair-api')]:
        # Mirror the package at its normal path. Never allow a symlink into the checkout.
        dest = work / 'current' / app
        with zipfile.ZipFile(archives / (folder + '.zip')) as archive:
            archive.extractall(work / folder)
        config = {'type':'path', 'url':'../../' + folder,
                  'options':{'symlink':False, 'versions':{'viames/'+folder:'5.0.0-dev'}}}
        project = json.loads((dest/'composer.json').read_text())
        project['repositories'][0] = config
        (dest/'composer.json').write_text(json.dumps(project))
        (dest/'composer.lock').unlink()
        execute('composer', 'update', '--no-dev', '--no-progress', '--no-plugins', '--no-scripts',
                '--optimize-autoloader', '--no-interaction', '--no-audit', cwd=dest)
    execute(sys.executable, '-B', 'prepare.py', 'slim', cwd=work)

    # Linux loads the PDO driver from the installed FPM ini files. All databases use private sockets.
    server = work / 'server.py'
    source = server.read_text()
    if with_alpha:
        # Reuse the exact same controller and all negative checks, including orphan revocation.
        source = source.replace("name=='api'", "name in ('api','alpha','alphaapi')")
        source = source.replace("name in ['pair','api']", "name in ['pair','api','alpha','alphaapi']")
        checks = work / 'checks.py'
        checks.write_text(checks.read_text().replace("app in ('pair','api')", "app in ('pair','api','alpha','alphaapi')"))
    if sys.platform.startswith('linux'):
        source = source.replace("'php-fpm','-n',", "'php-fpm',")
    server.write_text(source)
    gateway = work / 'gateway.py'
    source = gateway.read_text()
    built_in = subprocess.check_output(['httpd', '-l'], text=True)
    # Some Linux builds link unixd directly into the server.
    names = [name for name in ['mpm_event', 'unixd', 'authz_core', 'proxy', 'proxy_fcgi']
             if 'mod_' + name + '.c' not in built_in]
    source = source.replace("names=['mpm_event','unixd','authz_core','proxy','proxy_fcgi']", 'names=' + repr(names))
    for key in ['MaxSpareThreads', 'ThreadsPerChild', 'MaxRequestWorkers']:
        source = source.replace(key + ' 32', key + ' 160')
    gateway.write_text(source.replace('ServerLimit 1', 'ServerLimit 1\nThreadLimit 160'))
    sys.path.insert(0, str(work))


def configured(work):
    """Compile only the synthetic settings for the two checkouts. Never include machine secrets."""
    server = work / 'server.py'
    marker = "            (dest/'fixture.env').replace(dest/'.env')"
    source = server.read_text()
    if source.count(marker) != 1:
        raise ValueError('Unexpected fixture setup')
    # Parse the kit's own .env with Pair before FPM starts. The controls retain their original bootstrap.
    code = r"""
            if name in ('pair','api'):
                settings = subprocess.check_output(['php','-r',r"require 'vendor/autoload.php'; "
                    r"define('APPLICATION_PATH', getcwd()); $_ENV = []; "
                    r"\Pair\Core\Env::load(); echo var_export($_ENV, true);"], cwd=dest, text=True)
                entry = dest/'index.php'
                old = 'Application::getInstance()'
                assert entry.read_text().count(old) == 1
                entry.write_text(entry.read_text().replace(old, 'Application::fromConfig(' + settings + ')'))
                (dest/'.env').unlink()
"""
    server.write_text(source.replace(marker, marker + code))


def schedule(apps, n, rounds):
    """Shuffle route blocks. Rotate first position so no app always runs on a colder host."""
    rng = random.Random(351 + n)
    order = list(apps)
    rng.shuffle(order)
    routes = ['json', 'profile', 'orders']
    offsets = {route: i for i, route in enumerate(routes)}
    for index in range(rounds):
        rng.shuffle(routes)
        for route in routes:
            start = (index + offsets[route]) % len(order)
            for app in order[start:] + order[:start]:
                yield index + 1, app, route


def compare(dest, n, duration, rounds, orders_only=False, payload=None, preloaded=False):
    """Alternate identities and verify each response before reporting a nearest-rank percentile."""
    import run as bench
    with bench.ExitStack() as stack:
        path, sql = bench.services(stack, workers=4)
        tokens = bench.provision(sql)
        port = bench.apache(stack, path)
        bench.check_http(port, tokens)
        probes = bench.check(path, sql, tokens)
        if probes['api']['vendor_bytes'] >= 900 * 1024:
            raise RuntimeError('API size budget exceeded')
        # Keep contention runs comparable even when reusing the harness on a different host.
        if sql('SELECT @@global.general_log').strip() != '0':
            raise RuntimeError('Query tracing is still active')
        # Counts are SQL statements, independent of how many client round trips they use.
        for app in bench.apps:
            ops = ['SET', 'SELECT api_tokens', 'SELECT orders']
            if payload == 'deferred' and app in ('pair', 'api'):
                ops.insert(2, 'SELECT api_tokens')
            if probes[app + '/orders']['sql'] != ops:
                raise RuntimeError('Authenticated read no longer matches the reference workload')
        cases = schedule(bench.apps, n, rounds)
        with bench.clients(path, port, n) as pool, dest.open('x') as out:
            writer = csv.writer(out, lineterminator='\n')
            writer.writerow(['os','php','workers','clients','app','route','seconds','responses','rps','p50_us','p95_us','p99_us','sql','peak_php_bytes','vendor_bytes','round'] + (['series'] if payload else []))
            for sample, app, route in cases:
                if (orders_only or payload) and route != 'orders':
                    continue
                reqs = bench.pair_of_calls(app, route, tokens, 'http')
                for i, conn in enumerate(pool):
                    conn.send(('http', reqs if i % 2 == 0 else reqs[::-1]))
                for conn in pool:
                    if bench.receive(conn) != 'ready':
                        raise RuntimeError('Client warm-up failed')
                target = bench.tick() + 50_000_000
                for conn in pool:
                    conn.send((target, target + duration * 1_000_000_000))
                batches = [bench.receive(conn) for conn in pool]
                seconds = (max(b[1] for b in batches) - min(b[0] for b in batches)) / 1e9
                values = sorted(v for batch in batches for v in batch[2])
                count = len(values)
                percentiles = [values[math.ceil(q * count) - 1] for q in [.5,.95,.99]]
                probe = probes[app + '/' + route]
                row = [platform.system(),probe['php'],4,n,app,route,round(seconds,5),count,
                       round(count / seconds,2),*percentiles,len(probe['sql']),probe['peak'],probes[app]['vendor_bytes'],sample]
                if payload:
                    row.append('configured' if preloaded else {'names': 'display', 'profile': 'public', 'deferred': 'names'}[payload])
                writer.writerow(row)
                out.flush()
                print(row, flush=True)


def main():
    """Only use fresh, private service directories even if a run is interrupted."""
    parser = argparse.ArgumentParser()
    parser.add_argument('--clients', type=int, choices=[4, 16, 32, 64, 128], required=True)
    parser.add_argument('--seconds', type=int, choices=range(1, 46), default=30)
    parser.add_argument('--rounds', type=int, choices=range(1, 11), default=1)
    parser.add_argument('--with-alpha', action='store_true', help='Include both published alpha.2 controls')
    parser.add_argument('--orders-only', action='store_true', help='Time only orders after all policy and SQL checks')
    parser.add_argument('--orders-payload', choices=['names', 'profile', 'deferred'],
                        help='Time only orders with display name, all public profile fields or the prior name control')
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--configured', action='store_true', help='Use prepared Pair settings on the full profile workload')
    args = parser.parse_args()
    if args.configured and args.orders_payload != 'profile':
        parser.error('--configured requires --orders-payload profile')
    if not __debug__ or os.getuid() == 0 or args.output.exists():
        parser.error('Run as an ordinary user with assertions and a new CSV filename')
    with tempfile.TemporaryDirectory(prefix='pair-load-') as tmp:
        work = Path(tmp).resolve()
        os.environ['COMPOSER_HOME'] = str(work/'.composer')
        try:
            prepare(work, args.with_alpha)
            if args.orders_payload:
                from profile_cost import fixture
                fixture(work, args.orders_payload)
            if args.configured:
                configured(work)
            compare(args.output, args.clients, args.seconds, args.rounds, args.orders_only, args.orders_payload, args.configured)
        except Exception:
            for log in ['init.log', 'mysql.log', 'php.log', 'apache.log', 'gateway.log', 'current/slim.log']:
                if (work/log).is_file():
                    print((work/log).read_text()[-550:], file=sys.stderr)
            raise


if __name__ == '__main__':
    main()
