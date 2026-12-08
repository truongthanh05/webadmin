"""Run the real launcher with disposable keys; never rotate the panel's actual keys."""
from pathlib import Path
import json
import os
import re
import shutil
import socket
import subprocess
import tempfile
import time

ROOT = Path(__file__).resolve().parents[1]
RUNTIME = ROOT / '.runtime'
RUNTIME.mkdir(exist_ok=True)
folder = Path(tempfile.mkdtemp(prefix='key-rotation-', dir=RUNTIME))
env = os.environ.copy()
env['NRO_ADMIN_KEY_DIR'] = str(folder)
env['NRO_ADMIN_RUNTIME'] = str(folder)
config = folder / 'Config.properties'
config.write_text('# Isolated startup fixture: no database connection is used.\n')
command = ['powershell', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', str(ROOT / 'run.ps1')]
checks = 0
processes = []
logs = []

def expect(condition, label):
    global checks
    if not condition:
        raise AssertionError(label)
    checks += 1

def launch(*args, success=True):
    result = subprocess.run(command + list(args), env=env, capture_output=True, timeout=15)
    # Only report sanitized diagnostics: launcher output can contain disposable keys.
    error = re.sub(rb'[0-9a-f]{48}', b'[redacted]', result.stderr).decode(errors='replace')
    expect((result.returncode == 0) == success, 'launcher returned expected exit status: ' + error)

def keys():
    return [(folder / f'.panel-key-{index}').read_text().strip() for index in (1, 2)]

def php(code):
    fixture = folder / 'auth-check.php'
    fixture.write_text('<?php require ' + json.dumps((ROOT / 'AdminAuth.php').as_posix()) + ';' + code)
    result = subprocess.run(['php', str(fixture)], env=env, capture_output=True, timeout=10)
    expect(result.returncode == 0, 'real PHP authentication accepted the expected key lifecycle')

def free_port():
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        return str(probe.getsockname()[1])

def start():
    port = free_port()
    log = (folder / f'launch-{len(processes)}.log').open('wb')
    logs.append(log)
    child = subprocess.Popen(command + ['-Port', port, '-ConfigFile', str(config)],
                             env=env, stdout=log, stderr=log, creationflags=subprocess.CREATE_NO_WINDOW)
    processes.append(child)
    deadline = time.monotonic() + 15
    while time.monotonic() < deadline:
        if child.poll() is not None:
            raise AssertionError('isolated panel failed to start; key output is withheld')
        try:
            with socket.create_connection(('127.0.0.1', int(port)), timeout=.2):
                return child, port
        except OSError:
            time.sleep(.1)
    raise AssertionError('isolated panel did not listen in time')

def stop(child):
    if child.poll() is None:
        subprocess.run(['taskkill', '/PID', str(child.pid), '/T', '/F'],
                       capture_output=True, timeout=10, check=True)
        child.wait(timeout=10)

try:
    (folder / '.panel-key-1').write_text('a' * 48)
    (folder / '.panel-key-2').write_text('b' * 48)
    seen = set(keys())
    for _ in range(4):
        old = set(keys())
        launch('-InitializeKey')
        current = keys()
        expect(len(set(current)) == 2 and all(re.fullmatch('[0-9a-f]{48}', key) for key in current),
               'two different cryptographic 48-character keys per generation')
        expect(not old.intersection(current) and not seen.intersection(current), 'no previous key was reused')
        seen.update(current)
    old = keys()
    launch('-ShowKeys')
    expect(keys() == old, 'ShowKeys only displays the current keys')
    launch('-InitializeKey', '-PublicUrl', 'http://invalid.example', success=False)
    expect(keys() == old, 'invalid startup options do not change keys')
    php('''
        $sessions=[];foreach(AdminAuth::files() as $index=>$file){
            $id=AdminAuth::identity(trim(file_get_contents($file)));$owner='old-'.$index;
            if(!$id||!AdminAuth::claim($id,$owner))exit(1);
            $sessions[]=['admin_user'=>$id['user'],'lease_owner'=>$owner,
                'key_fingerprint'=>$id['fingerprint'],'expires'=>time()+100];
        }file_put_contents(getenv('NRO_ADMIN_RUNTIME').'/old-sessions.json',json_encode($sessions));
    ''')
    (folder / 'old-keys.json').write_text(json.dumps(old))
    child, port = start()
    current = keys()
    expect(not set(current).intersection(seen), 'normal PHP server startup rotates both keys')
    php('''
        $dir=getenv('NRO_ADMIN_RUNTIME');
        foreach(json_decode(file_get_contents($dir.'/old-keys.json'),true) as $key)
            if(AdminAuth::identity($key)!==null)exit(1);
        foreach(json_decode(file_get_contents($dir.'/old-sessions.json'),true) as $session)
            if(AdminAuth::validate($session))exit(2);
        foreach(AdminAuth::files() as $index=>$file){
            $id=AdminAuth::identity(trim(file_get_contents($file)));
            if(!$id||$id['user']!==$index+1||!AdminAuth::claim($id,'new-'.$index))exit(3);
            if(AdminAuth::claim($id,'other-browser'))exit(4);
        }
    ''')
    launch('-ShowKeys')
    expect(keys() == current, 'viewing keys while the panel is running does not rotate them')
    launch('-Port', port, '-ConfigFile', str(config), success=False)
    expect(keys() == current, 'an occupied port does not invalidate active keys')
    launch('-Port', free_port(), '-ConfigFile', str(config), success=False)
    expect(keys() == current, 'a second panel using the same key directory cannot rotate active keys')
    stop(child)
    child, _ = start()
    expect(not set(keys()).intersection(current), 'restarting the real web server creates another new pair')
    stop(child)
    print(json.dumps({'keyRotationChecks': checks, 'realWebStarts': 2, 'passed': True}))
finally:
    for child in processes:
        stop(child)
    for log in logs:
        log.close()
    assert folder.resolve().parent == RUNTIME.resolve() and folder.name.startswith('key-rotation-')
    shutil.rmtree(folder)
