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
    source = controller.read_text()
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
		return $this->jsonResponse(['id'=>$id, 'name'=>$user->fullName, 'deferred'=>$pending, 'loaded'=>$user->isLoaded()]);"""))


def verify(bench, app, session, keys):
    """Exercise owner scoping, denial and both independent quota keys."""
    def query(route, key, status, change=False, method='GET'):
        headers = bench.http_headers(app, route, keys.get(key))
        if change:
            headers['X-Fixture-Change'] = 'yes'
        session.request(method, '/api/' + route, headers=headers)
        response = session.getresponse()
        content = response.read()
        assert response.status == status, (app, route, status, response.status)
        assert 'application/json' in response.getheader('Content-Type', '')
        assert all(value.encode() not in content for value in keys.values())
        if status != 200:
            assert b'User One' not in content and b'User Two' not in content
        if status == 429:
            assert response.getheader('Retry-After')
        return json.loads(content)

    expected = json.loads(bench.expected('orders', 1))
    assert query('orders', 'first', 200) == expected
    assert query('profile', 'first', 200) == dict(id=1, name='User One', deferred=True, loaded=True)
    assert query('orders', 'first', 200) == expected
    query('orders', 'first', 429)
    assert query('profile', 'second', 200, method='POST') == dict(id=2, name='User Two', deferred=False, loaded=True)
    query('profile', 'second', 401, change=True)
    query('orders', 'second', 401)
    for invalid in [None, 'locked', 'disabled', 'expired', 'revoked']:
        query('orders', invalid, 401)
    # The revoked second token, expired credential and revoked credential consumed the IP allowance.
    query('orders', 'expired', 429)
    print(app, 'passed 13 authenticated HTTP and denial checks')


def main():
    """Use disposable local services, independent of application or production databases."""
    if not __debug__ or os.getuid() == 0:
        raise SystemExit('Run as an ordinary user with assertions enabled')
    with tempfile.TemporaryDirectory(prefix='pair-policy-') as name:
        work = Path(name).resolve()
        os.environ['COMPOSER_HOME'] = str(work / '.composer')
        scale.prepare(work)
        fixture(work)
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
    main()
