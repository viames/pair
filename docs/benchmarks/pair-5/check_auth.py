"""Verify the two Pair builds with throttling enabled outside all timed windows."""
import http.client
import json
import os
from pathlib import Path
import tempfile

import scale


def fixture(work):
    """Modify only the temporary test app. The header simulates a revocation between two reads."""
    root = work / 'fixtures' / 'pair'
    env = root / 'fixture.env'
    settings = env.read_text().replace('PAIR_API_RATE_LIMIT_ENABLED=false', 'PAIR_API_RATE_LIMIT_ENABLED=true')
    env.write_text(settings + '\nPAIR_API_RATE_LIMIT_MAX_ATTEMPTS=3\nPAIR_API_RATE_LIMIT_DECAY_SECONDS=120\n')
    controller = root / 'modules/api/controller.php'
    source = controller.read_text().replace('private int $keyUser;', """public const array BEARER_PROFILE_ACTIONS = ['profile'];
	private int $keyUser;""")
    # A custom middleware can change the identity. Its actions must use the live User path.
    source = source.replace('parent::_init();', """parent::_init();
		if ('yes' === $this->request->header('X-Fixture-Middleware')) {
			$this->middleware(new class implements Middleware {
				public function handle(Request $request, callable $next): mixed {
					return $next($request);
				}
			});
		}""")
    source = source.replace('return $this->jsonResponse(Database::load(ORDERS,', """if (null !== $this->bearerProfile) {
			throw new LogicException('Unexpected profile on a non-declared route');
		}
		return $this->jsonResponse(Database::load(ORDERS,""")
    action = "return $this->jsonResponse(['id'=>$this->requireAuth()->id]);"
    if source.count(action) != 1:
        raise RuntimeError('Unexpected profile fixture')
    controller.write_text(source.replace(action, r"""$user = $this->requireAuth();
		$id = $user->id;
		$pending = (new \ReflectionClass($user))->isUninitializedLazyObject($user);
		if ('yes' === $this->request->header('X-Fixture-Change')) {
			Database::run('UPDATE api_tokens SET revoked_at=UTC_TIMESTAMP() WHERE access_token_hash=?',
				[hash('sha256', $this->requireBearer())]);
		}
		return $this->jsonResponse(['id'=>$id, 'name'=>$user->fullName, 'deferred'=>$pending, 'loaded'=>$user->isLoaded(), 'snapshot'=>$this->bearerProfile]);"""))


def verify(bench, app, session, keys):
    """Exercise owner scoping, denial and both independent quota keys."""
    def query(route, key, status, change=False, method='GET', middleware=False):
        headers = bench.http_headers(app, route, keys.get(key))
        if middleware:
            headers['X-Fixture-Middleware'] = 'yes'
        if change:
            headers['X-Fixture-Change'] = 'yes'
        session.request(method, '/api/' + route, headers=headers)
        response = session.getresponse()
        content = response.read()
        assert response.status == status, (app, route, status, response.status)
        assert 'application/json' in response.getheader('Content-Type', '')
        assert all(value.encode() not in content for value in keys.values())
        if status != 200:
            assert all(value not in content for value in (b'User One', b'User Two', b'"username"', b'"email"', b'"surname"'))
        if status == 429:
            assert response.getheader('Retry-After')
        return json.loads(content)

    expected = json.loads(bench.expected('orders', 1))
    assert query('orders', 'first', 200) == expected
    snapshot = dict(id=1, username='first', email=None, name='User', surname='One')
    assert query('profile', 'first', 200) == dict(id=1, name='User One', deferred=True, loaded=True, snapshot=snapshot)
    assert query('orders', 'first', 200) == expected
    query('profile', 'first', 429)
    assert query('profile', 'second', 200, method='POST') == dict(id=2, name='User Two', deferred=False, loaded=True, snapshot=None)
    assert query('profile', 'second', 200, middleware=True) == dict(id=2, name='User Two', deferred=True, loaded=True, snapshot=None)
    query('profile', 'second', 401, change=True)
    query('orders', 'second', 401)
    for invalid in [None, 'locked', 'disabled', 'expired', 'revoked']:
        query('profile', invalid, 401)
    # The revoked second token, expired credential and revoked credential consumed the IP allowance.
    query('profile', 'expired', 429)
    print(app, 'passed 14 authenticated HTTP and denial checks')


def main(configured=False):
    """Use disposable local services, independent of application or production databases."""
    if not __debug__ or os.getuid() == 0:
        raise SystemExit('Run as an ordinary user with assertions enabled')
    with tempfile.TemporaryDirectory(prefix='pair-policy-') as name:
        work = Path(name).resolve()
        os.environ['COMPOSER_HOME'] = str(work / '.composer')
        scale.prepare(work)
        fixture(work)
        if configured:
            scale.configured(work)
        import run as bench
        with bench.ExitStack() as stack:
            path, sql = bench.services(stack, workers=4)
            port = bench.apache(stack, path)
            for app in ('api', 'pair'):
                session = http.client.HTTPConnection('127.0.0.1', port, timeout=10)
                try:
                    verify(bench, app, session, bench.provision(sql))
                finally:
                    session.close()


if __name__ == '__main__':
    import argparse
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--configured', action='store_true', help='Exercise the explicit application configuration')
    main(parser.parse_args().configured)
