"""Verify archive pagination and correlated filters on disposable MySQL with anonymous counts."""
import argparse
import json
import os
from pathlib import Path
import secrets
import subprocess

from run import server
from workload import DIGESTS

HERE = Path(__file__).resolve().parent
REPEATS = 20


def seed(sql, profile):
    """Use only the number of articles and anonymous term frequencies. Assign new synthetic links."""
    count = profile['articles']
    if type(count) is not int or not 100 <= count <= 10000:
        raise ValueError('Expected 100 to 10000 articles')
    topics = []
    links = []
    for group in ('categories', 'tags'):
        weights = profile[group]
        if not isinstance(weights, list) or not 2 <= len(weights) <= 1000:
            raise ValueError('Expected 2 to 1000 weights per taxonomy')
        for i, weight in enumerate(weights, start=1):
            if type(weight) is not int or not 1 <= weight <= count or len(links)+weight > 100000:
                raise ValueError('Invalid term frequencies')
            topics.append(f"('{group}','term{i:05d}')")
            # A circular run reproduces clustered topics without retaining any original membership.
            for j in range(weight):
                article = 1 + (count - 1 - i*31 - j) % count
                links.append(f"({article},'{group}','term{i:05d}')")
    sql(f"""
        CREATE DATABASE archive_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
        USE archive_demo;
        CREATE TABLE articles (
            id BIGINT UNSIGNED PRIMARY KEY, published_at VARCHAR(40) NOT NULL, payload TEXT NOT NULL,
            INDEX articles_date (published_at DESC,id DESC)
        ) ENGINE=InnoDB;
        CREATE TABLE terms (
            taxonomy ENUM('categories','tags') NOT NULL, slug VARCHAR(255) NOT NULL, PRIMARY KEY(taxonomy,slug)
        ) ENGINE=InnoDB;
        CREATE TABLE article_terms (
            article_id BIGINT UNSIGNED NOT NULL, taxonomy ENUM('categories','tags') NOT NULL, slug VARCHAR(255) NOT NULL,
            PRIMARY KEY(article_id,taxonomy,slug), INDEX topic (taxonomy,slug,article_id),
            FOREIGN KEY(article_id) REFERENCES articles(id), FOREIGN KEY(taxonomy,slug) REFERENCES terms(taxonomy,slug)
        ) ENGINE=InnoDB;
        SET SESSION cte_max_recursion_depth=10000;
        INSERT INTO articles WITH RECURSIVE seq(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM seq WHERE n<{count})
            SELECT n,DATE_FORMAT(TIMESTAMPADD(HOUR,MOD(n*37,997),'2026-01-01'),'%Y-%m-%dT%H:%i:%sZ'),
                   REPEAT('x',128) FROM seq;
        INSERT INTO terms VALUES {','.join(topics)};
        INSERT INTO article_terms VALUES {','.join(links)};
        ANALYZE TABLE articles, terms, article_terms;
    """)
    return dict(articles=count, terms=len(topics), links=len(links))


def statements():
    """Cover date pagination, exclusions, taxonomy lookups and deliberately unsupported queries."""
    page = 'SELECT a.id FROM articles a WHERE a.id NOT IN (3,5,7) AND '
    recent = ' ORDER BY a.published_at DESC,a.id DESC LIMIT 12'
    child = ("SELECT 1 FROM article_terms t WHERE t.article_id=a.id AND t.taxonomy='tags' "
             "AND t.slug IN ('term00001','term00002')")
    return [
        page + 'EXISTS (' + child + ')' + recent,
        page + 'NOT EXISTS (' + child + ')' + recent,
        page + '(' + child + ' LIMIT 1) IS NULL' + recent,
        page + "1=(SELECT 1 FROM article_terms t WHERE t.article_id=a.id AND t.taxonomy IN ('tags','categories') "
               "AND t.slug IN ('term00001') LIMIT 1)" + recent + ' OFFSET 1',
        page + "a.published_at>='2026-01-01' AND a.published_at<'2026-02-01'" + recent + ' OFFSET 1',
        'SELECT id FROM articles WHERE id>5 AND id NOT IN (6,7,9) ORDER BY id LIMIT 20',
        'SELECT a.id FROM articles a' + recent,
        'SELECT id FROM articles WHERE id IN (12,14,18) ORDER BY id',
        "SELECT t.article_id FROM article_terms t WHERE t.taxonomy='categories' AND t.slug IN ('term00001')",
        'SELECT COUNT(*) FROM articles WHERE id NOT IN (3,5,7)',
        'SELECT t.taxonomy,COUNT(*) FROM article_terms t GROUP BY t.taxonomy',
        'SELECT id FROM articles WHERE id=2 UNION ALL SELECT id FROM articles WHERE id=3',
    ]


def inspect(binary, folder, password, table=None):
    """Use only the reader account and fail if the CLI discloses a private value or offers DDL."""
    cmd = ['php', str(binary), 'db:indexes', '--path='+str(folder), '--workload', '--explain', '--json', '--check']
    if table:
        cmd.append('--table='+table)
    result = subprocess.run(cmd, text=True, capture_output=True,
                            env={k: v for k, v in os.environ.items() if not k.startswith('DB_')})
    if result.returncode not in (0, 2) or any(t in result.stdout+result.stderr for t in (password, 'term00001', 'SELECT ')):
        raise RuntimeError('Diagnostic failure or disclosure')
    report = json.loads(result.stdout)
    if report['up'] or report['down'] or result.returncode != (2 if report['findings'] else 0):
        raise RuntimeError('Unexpected migration or check status')
    return report['workload']


def measure(sql, query):
    """Check the real parameter plan and isolated statement counter deltas for a page."""
    key = sql('USE archive_demo; EXPLAIN FORMAT=TRADITIONAL '+query).splitlines()
    plan = [[row.split('\t')[2], row.split('\t')[6]] for row in key]
    warm = sql('USE archive_demo; '+query)
    counters = (f"SELECT SUM(COUNT_STAR),SUM(SUM_ROWS_EXAMINED),SUM(SUM_TIMER_WAIT) FROM {DIGESTS} "
                "WHERE SCHEMA_NAME='archive_demo' AND DIGEST_TEXT LIKE 'SELECT % FROM %'")
    before = list(map(int, sql(counters).split()))
    rows = sql('USE archive_demo;\n'+(query+';\n')*100)
    calls, examined, elapsed = [a-b for a, b in zip(map(int, sql(counters).split()), before)]
    if calls != 100 or not warm or rows != warm*100:
        raise RuntimeError('Page result mismatch')
    return warm, dict(plan=plan, calls=calls, examined=examined, mean_us=round(elapsed/calls/1e6, 2))


def run(binary, profile, reference):
    """Compare both parsers on the same counters. Hide and restore only the disposable date index."""
    with server() as (socket, sql):
        data = dict(version=sql('SELECT VERSION()').strip(), rows=seed(sql, profile))
        password = secrets.token_hex(18)
        (socket.parent/'.env').write_text(f"DB_HOST=localhost;unix_socket={socket}\nDB_NAME=archive_demo\n"
                                          f"DB_USER=archive_reader\nDB_PASS={password}\n")
        sql(f"""CREATE USER 'archive_reader'@'localhost' IDENTIFIED BY '{password}';
            GRANT SELECT ON archive_demo.* TO 'archive_reader'@'localhost';
            GRANT SELECT (SCHEMA_NAME,DIGEST_TEXT,COUNT_STAR,SUM_ERRORS,SUM_ROWS_EXAMINED,
                SUM_ROWS_SENT,SUM_NO_INDEX_USED,SUM_SORT_ROWS,SUM_TIMER_WAIT,SUM_ROWS_AFFECTED)
                ON {DIGESTS} TO 'archive_reader'@'localhost';""")
        queries = statements()
        data['executions'] = len(queries)*REPEATS
        sql('USE archive_demo;\n'+(';\n'.join(queries)+';\n')*REPEATS)
        if reference:
            data['reference'] = inspect(reference, socket.parent, password)
        report = data['current'] = inspect(binary, socket.parent, password)
        coverage = report['coverage']
        if (report['suggestions'] or report['observed'] != len(queries) or report['matched'] != 10
                or coverage['matched']['executions'] != 10*REPEATS or coverage['unsupported']['digests'] != 1
                or coverage['noPath']['digests'] != 1 or sum(g['executions'] for g in coverage.values()) != data['executions']):
            raise RuntimeError(f"Unexpected coverage {coverage} or advice {report['suggestions']}")
        if len(report['plans']) != 10 or not all(p['status'] == 'estimated' for p in report['plans']):
            raise RuntimeError('Missing EXPLAIN plans')
        scoped = inspect(binary, socket.parent, password, 'article_terms')
        if (scoped['matched'] != 6 or scoped['coverage']['outsideTable']['digests'] != 4
                or any(step['table'] != 'article_terms' for p in scoped['plans'] for step in p['steps'])):
            raise RuntimeError('Incorrect correlated table scope')

        sql('ALTER TABLE archive_demo.articles ALTER INDEX articles_date INVISIBLE')
        hidden = data['hidden'] = inspect(binary, socket.parent, password)
        keys = [(s['table'], s['key'], s['executions']) for s in hidden['suggestions']]
        if (keys != [('articles', 'published_at,id', 6*REPEATS)]
                or 'invisible-index' not in hidden['suggestions'][0]['warnings']):
            raise RuntimeError(f'Unexpected missing date key {keys}')
        first, data['without'] = measure(sql, queries[0])
        sql('ALTER TABLE archive_demo.articles ALTER INDEX articles_date VISIBLE')
        second, data['with'] = measure(sql, queries[0])
        if first != second or inspect(binary, socket.parent, password)['suggestions']:
            raise RuntimeError('Restored index or results do not match')
        return data


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--binary', type=Path, default=HERE/'../../../bin/pair')
    parser.add_argument('--reference', type=Path, help='Also run an earlier Pair workload CLI for comparison')
    parser.add_argument('--profile', type=Path, help='Optional anonymous frequency counts')
    args = parser.parse_args()
    profile = json.loads(args.profile.read_text()) if args.profile else {
        'articles': 2000, 'categories': [800, 500, 300, 200], 'tags': [1000, 400, 100, 20, 10, 1]}
    print(json.dumps(run(args.binary.resolve(), profile, args.reference), indent=2))
