"""Create matched orders responses in the verified, temporary HTTP kit."""
from pathlib import Path
import subprocess
import sys


def replace(src, old, new):
    """Refuse an unexpected fixture version."""
    if src.count(old) != 1:
        raise ValueError(f'Unexpected benchmark source for {old!r}')
    return src.replace(old, new)


def fixture(work, payload):
    """Use the same public fields, two alternating identities and orders query in every app."""
    full = payload == 'profile'
    legacy = payload == 'deferred'
    controller = work / 'fixtures/pair/modules/api/controller.php'
    source = controller.read_text()
    if not legacy:
        source = replace(source, 'private int $keyUser;', """public const array BEARER_PROFILE_ACTIONS = ['orders'];
	private int $keyUser;""")
    # Both alpha.2 builds use the original User object. The checkout requests its public snapshot.
    if full:
        action = """$profile = $this->bearerProfile ?? $this->mobileAuthUserSnapshot($owner);
		return $this->jsonResponse(['profile'=>$profile,'orders'=>Database::load(ORDERS, [$owner->id])]);"""
    elif legacy:
        action = """return $this->jsonResponse(['name'=>$owner->fullName,'orders'=>Database::load(ORDERS, [$owner->id])]);"""
    else:
        action = """$name = isset($this->bearerProfile)
			? $this->bearerProfile['name'].' '.$this->bearerProfile['surname'] : $owner->fullName;
		return $this->jsonResponse(['name'=>$name,'orders'=>Database::load(ORDERS, [$owner->id])]);"""
    controller.write_text(replace(source,
        'return $this->jsonResponse(Database::load(ORDERS, [$this->requireAuth()->id]));',
        '$owner = $this->requireAuth();' + "\n\t\t" + action))

    shared = work / 'fixtures/shared.php'
    fields = 'u.username, u.email, u.name, u.surname' if full else 'u.name, u.surname'
    value = ("['id'=>(int)$row->user_id, 'username'=>$row->username, 'email'=>$row->email,"
             "'name'=>$row->name, 'surname'=>$row->surname]" if full else "$row->name . ' ' . $row->surname")
    key = 'profile' if full else 'name'
    source = replace(shared.read_text(), 'u.enabled, u.faults FROM', f'u.enabled, u.faults, {fields} FROM')
    source = replace(source, 'return [(int)$row->user_id, $db];', f'return [(int)$row->user_id, $db, {value}];')
    shared.write_text(replace(source, "? benchRows($db, $id) :", f"? ['{key}'=>$user[2],'orders'=>benchRows($db, $id)] :"))

    # One nullable address and one populated address ensure both JSON contracts are checked.
    if full:
        with (work / 'schema.sql').open('a') as schema:
            schema.write("\nUPDATE bench.users SET email='first@example.test' WHERE id=1;\n")
    expected = ("dict(id=uid,username={1:'first',2:'second'}[uid],email='first@example.test' if uid==1 else None,"
                "name='User',surname={1:'One',2:'Two'}[uid])" if full else "{1:'User One',2:'User Two'}[uid]")
    checks = work / 'checks.py'
    source = replace(checks.read_text(), '    return json.dumps(data,',
                     "    if route=='orders': data=dict(" + key + "=" + expected + ",orders=data)\n    return json.dumps(data,")
    if legacy:
        source = replace(source, '            assert ops==expectedSQL[route]',
            """            if route=='orders' and app in ('api','pair'):
                expectedSQL[route].insert(2,'SELECT api_tokens')
            assert ops==expectedSQL[route]""")
    checks.write_text(source)


def main():
    """Reproduce the original four-statement, deferred-name control at 32 clients."""
    if len(sys.argv) != 2 or not __debug__:
        raise SystemExit('Pass a new output file and enable assertions')
    subprocess.run([sys.executable, '-B', str(Path(__file__).with_name('scale.py')), '--clients', '32',
                    '--orders-payload', 'deferred', '--with-alpha', '--rounds', '5', '--seconds', '6',
                    '--output', sys.argv[1]], check=True)


if __name__ == '__main__':
    main()
