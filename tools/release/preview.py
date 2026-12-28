"""Build, test and optionally publish one coordinated Pair 5 prerelease from clean commits."""
import argparse
import hashlib
import io
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[2]


def run(folder, *command):
    """Stop immediately on error. Keep repository paths out of command strings."""
    subprocess.run(command, cwd=folder, check=True)


def git(folder, *args):
    """Read Git metadata without changing the caller's index."""
    return subprocess.check_output(['git', *args], cwd=folder, text=True).strip()


def require(condition, message):
    if not condition:
        raise SystemExit(message)


def archive(root, dest, version, package):
    """Use exactly the tracked dist contents, adding an artifact version only to the ZIP."""
    raw = subprocess.check_output(['git', 'archive', '--format=zip', 'HEAD'], cwd=root)
    with zipfile.ZipFile(io.BytesIO(raw)) as source, zipfile.ZipFile(dest, 'x') as out:
        metadata = json.loads(source.read('composer.json'))
        require(metadata['name'] == 'viames/' + package, 'Wrong source package')
        if package == 'pair-starter':
            require(metadata['require']['viames/pair'] == version, 'Update the starter constraint first')
        metadata['version'] = version
        for item in source.infolist():
            if not item.is_dir():
                content = json.dumps(metadata, indent=2).encode() if item.filename == 'composer.json' else source.read(item)
                out.writestr(item, content)


def verify(dist, version):
    """Install from local Composer artifacts, with the public registry disabled."""
    with tempfile.TemporaryDirectory() as tmp:
        base = Path(tmp)
        repository = {'type':'artifact', 'url':str(dist)}
        home = base / 'home'
        home.mkdir()
        (home/'config.json').write_text(json.dumps({'repositories':[repository, {'packagist.org':False}]}))
        env = dict(os.environ, COMPOSER_HOME=str(home), COMPOSER_DISABLE_NETWORK='1')
        subprocess.run(['composer','--no-plugins','create-project','--no-interaction','--no-audit',
                        '--repository='+json.dumps(repository),'viames/pair-starter','demo',version],
                       cwd=base, env=env, check=True)
        run(base/'demo','php','tests/http.php')
        (base/'composer.json').write_text(json.dumps({'name':'test/consumer','require':{'viames/pair-api':version}}))
        subprocess.run(['composer','--no-plugins','install','--no-dev','--no-progress','--optimize-autoloader',
                        '--no-scripts','--no-interaction'],cwd=base,env=env,check=True)
        run(base,'php','vendor/bin/pair','upgrade:check','--help')
        for folder, package in [(base,'viames/pair-api'), (base/'demo','viames/pair')]:
            lock = json.loads((folder/'composer.lock').read_text())
            require([(p['name'],p['version']) for p in lock['packages']] == [(package,version)], 'Unexpected lock')
        size = sum(p.stat().st_size for p in (base/'vendor').rglob('*') if p.is_file() and not p.is_symlink())
        print('Optimized API vendor bytes:',size,flush=True)
        require(size < 900 * 1024, 'API budget exceeded')


def publish(projects, dist, version):
    """Preflight all three repositories before the first push. Never replace tags or releases."""
    for name, (path,branch) in projects.items():
        remote = git(path,'remote','get-url','--push','origin')
        require(remote in ['https://github.com/viames/'+name+'.git', 'git@github.com:viames/'+name+'.git'], 'Unexpected remote')
        require(git(path,'branch','--show-current') == branch, 'Wrong release branch')
        require(not git(path,'status','--porcelain'), 'Commit reviewed changes before releasing')
        ref = 'refs/tags/'+version
        require(not git(path,'tag','-l',version) and not git(path,'ls-remote','--tags','origin',ref), 'Version already exists')
        run(path,'git','push','--dry-run','--no-follow-tags','origin','HEAD:refs/heads/'+branch)
    mirror = projects['pair-api'][0]
    expected = {p.relative_to(dist/'mirror').as_posix():p.read_bytes() for p in (dist/'mirror').rglob('*') if p.is_file()}
    tracked = git(mirror,'ls-files').splitlines()
    require(set(tracked) == set(expected) and all((mirror/p).read_bytes() == expected[p] for p in tracked),
            'Commit the generated mirror directory exactly before publishing')
    for name,(path,branch) in projects.items():
        run(path,'git','tag','-a',version,'-m',name+' '+version)
        run(path,'git','push','--atomic','--no-follow-tags','origin','HEAD:refs/heads/'+branch,'refs/tags/'+version)
        notes = ('Pair 5 development preview. Test in an isolated project. Keep the previous application and lock for rollback. '
                 '[Getting started and migration](https://github.com/viames/pair/blob/'+version+'/UPGRADE_V5.md) · '
                 '[Benchmark](https://viames.github.io/pair/docs/benchmarks/pair-5/)')
        run(path,'gh','release','create',version,str(dist/'archives'/(name+'.zip')),'--repo','viames/'+name,
            '--verify-tag','--prerelease','--title',name+' '+version,'--notes',notes)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('version')
    parser.add_argument('starter',type=Path)
    parser.add_argument('output',type=Path)
    parser.add_argument('--publish',type=Path,metavar='REVIEWED_API_CHECKOUT')
    args = parser.parse_args()
    version = args.version
    require(re.fullmatch(r'5\.\d+\.\d+-(alpha|beta|rc)\.[1-9]\d*',version), 'Expected a Pair 5 preview tag')
    starter, dest = args.starter.resolve(), args.output.resolve()
    for path in [ROOT,starter]:
        require(not git(path,'status','--porcelain'), 'Commit the reviewed source first')
    dest.mkdir()
    dist = dest / 'archives'
    dist.mkdir()
    archive(ROOT,dist/'pair.zip',version,'pair')
    archive(starter,dist/'pair-starter.zip',version,'pair-starter')
    run(ROOT,'php','scripts/package-api.php',dist/'pair.zip',dist/'pair-api.zip',version)
    mirror = dest/'mirror'
    with zipfile.ZipFile(dist/'pair-api.zip') as api:
        api.extractall(mirror)
    (mirror/'bin/pair').chmod(0o755)
    # Packagist reads the tag. Local artifact repositories require a version field instead.
    meta = json.loads((mirror/'composer.json').read_text())
    del meta['version']
    (mirror/'composer.json').write_text(json.dumps(meta,indent=2)+'\n')
    run(mirror,'composer','validate','--strict')
    verify(dist,version)
    sums = ''.join(hashlib.sha256(p.read_bytes()).hexdigest()+'  '+p.name+'\n' for p in sorted(dist.glob('*.zip')))
    (dist/'SHA256SUMS').write_text(sums)
    print(sums,flush=True)
    if args.publish:
        publish({'pair':(ROOT,'v5'),'pair-api':(args.publish.resolve(),'main'),'pair-starter':(starter,'main')},dest,version)


if __name__ == '__main__':
    main()
