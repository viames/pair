"""Run from the root of viames/pair at 1d4741f to measure GET orders with names.
Usage: python3 -B docs/benchmarks/pair-5/profile_cost.py /path/to/unused.csv
Requires the same dependencies as docs/benchmarks/pair-5/scale.py.
"""
from pathlib import Path
import os
import subprocess
import sys
import tempfile

root = Path.cwd()
bench = root / 'docs/benchmarks/pair-5'


def replace(src, old, new):
    """Refuse an unexpected fixture or harness version."""
    if src.count(old) != 1:
        raise ValueError(f'Unexpected benchmark source for {old!r}')
    return src.replace(old, new)


def fixture(work):
    """Return a full name and twenty orders for each verified owner."""
    controller = work / 'fixtures/pair/modules/api/controller.php'
    controller.write_text(replace(controller.read_text(),
        'return $this->jsonResponse(Database::load(ORDERS, [$this->requireAuth()->id]));',
        """$owner = $this->requireAuth();
        return $this->jsonResponse(['name'=>$owner->fullName,'orders'=>Database::load(ORDERS, [$owner->id])]);"""))
    shared = work / 'fixtures/shared.php'
    source = replace(shared.read_text(), 'u.enabled, u.faults FROM', 'u.enabled, u.faults, u.name, u.surname FROM')
    source = replace(source, 'return [(int)$row->user_id, $db];',
                     "return [(int)$row->user_id, $db, $row->name . ' ' . $row->surname];")
    shared.write_text(replace(source, "? benchRows($db, $id) :", "? ['name'=>$user[2],'orders'=>benchRows($db, $id)] :"))
    checks = work / 'checks.py'
    source = replace(checks.read_text(), '    return json.dumps(data,',
                     "    if route=='orders': data={'name':{1:'User One',2:'User Two'}[uid],'orders':data}\n    return json.dumps(data,")
    checks.write_text(replace(source, '            assert ops==expectedSQL[route]',
        """            if route=='orders' and app in ('api','pair'):
                expectedSQL[route].insert(2,'SELECT api_tokens')
            assert ops==expectedSQL[route]"""))


def main():
    """Adapt a private copy of the runner and verify the extra profile SELECT on both v5 builds."""
    if len(sys.argv) != 2 or not __debug__ or os.getuid() == 0:
        raise SystemExit(__doc__)
    source = (bench / 'scale.py').read_text()
    source = replace(source, 'HERE = Path(__file__).resolve().parent', 'HERE = Path(' + repr(str(bench)) + ')')
    source = replace(source, '            compare(args.output,',
        '            from profile_cost import fixture\n            fixture(work)\n            compare(args.output,')
    source = replace(source, "!= ['SET', 'SELECT api_tokens', 'SELECT orders']:",
        "!= ['SET', 'SELECT api_tokens'] + (['SELECT api_tokens'] if app in ('api','pair') else []) + ['SELECT orders']:")
    with tempfile.TemporaryDirectory(prefix='profile-check-') as name:
        script = Path(name) / 'extra.py'
        script.write_text(source)
        (Path(name) / 'profile_cost.py').write_bytes(Path(__file__).read_bytes())
        subprocess.run([sys.executable, '-B', str(script), '--clients', '32', '--orders-only',
                        '--with-alpha', '--rounds', '5', '--seconds', '6', '--output', sys.argv[1]], check=True)


if __name__ == '__main__':
    main()
