"""Launcher and bridge diagnostics; private files, mock HTTP, SQLite, no game or MySQL startup."""
from pathlib import Path
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
import json,os,socket,subprocess,threading,uuid,zipfile

ROOT=Path(__file__).resolve().parents[1]
FOLDER=ROOT/'.runtime'/('bridge-startup-'+uuid.uuid4().hex)
SERVER=FOLDER/'NRONG_source/SRC_NRO';SERVER.mkdir(parents=True)
(SERVER/'lib').mkdir()
CONFIG=SERVER/'Config.properties'
def free_port():
    with socket.socket() as sock:sock.bind(('127.0.0.1',0));return sock.getsockname()[1]
CONFIG.write_text('database.name=bridge_diagnostics\nserver.port=14449\n',encoding='ascii')
JAR=ROOT.parent/'NRONG_source/outputs/nm_td_v2/SRC_NRO-power-v2.jar'
env=os.environ.copy();env.update(NRO_ADMIN_CONFIG=str(CONFIG),NRO_GAME_ADMIN_PORT=str(free_port()))
env.pop('NRO_GAME_ADMIN_KEYFILE',None)
checks=[]
def check(value,label):
    if not value:raise RuntimeError(label)
    checks.append(label)
def powershell(script,*args,good=True):
    result=subprocess.run(['powershell','-NoProfile','-ExecutionPolicy','Bypass','-File',str(ROOT/script),'-ConfigFile',str(CONFIG),*map(str,args)],env=env,capture_output=True,text=True)
    check((result.returncode==0)==good,script+' expected exit status')
    return result.stdout+result.stderr
def php(scenario):
    result=subprocess.run(['php',str(ROOT/'tests/bridge_diagnostics.php'),scenario],env=env,capture_output=True,text=True)
    check(result.returncode==0,'PHP diagnostic '+scenario)
def php_key_path():
    code='<?php require '+json.dumps(str(ROOT/'PanelPaths.php'))+'; echo PanelPaths::bridgeKeyFile();'
    result=subprocess.run(['php'],input=code,env=env,capture_output=True,text=True,check=True)
    return Path(result.stdout.strip()).resolve()

mode='success'
class Bridge(BaseHTTPRequestHandler):
    def log_message(self,*args):pass
    def do_GET(self):
        status=200
        if mode=='auth':status=403;payload={'error':'fixture auth'}
        elif mode=='old':status=404;payload={'error':'old route'}
        elif mode=='server':status=503;payload={'error':'fixture failure'}
        elif self.path=='/capabilities':payload={'operationsVersion':0 if mode=='oldcap' else 1,'itemGrantApi':True}
        else:payload={'maps':[]}
        body=json.dumps(payload).encode();self.send_response(status);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body)

php('missing')
(SERVER/'.admin-bridge.key').write_text('bad',encoding='ascii');php('invalid');(SERVER/'.admin-bridge.key').unlink()
check(php_key_path()==(SERVER/'.admin-bridge.key').resolve(),'PHP standalone key location')
output=powershell('start-game.ps1','-JarFile',JAR,'-CheckOnly')
check('Operations API classes: OK' in output,'correct deployed JAR accepted')
check(not (SERVER/'.admin-bridge.key').exists(),'check-only never creates a key')
old=FOLDER/'old.jar'
with zipfile.ZipFile(old,'x') as archive:archive.writestr('server/AdminPanelBridge.class','old')
output=powershell('start-game.ps1','-JarFile',old,'-CheckOnly',good=False)
check('lacks the new admin operations API' in output,'old deployed JAR rejected before launch')
fake=FOLDER/'fake-java.cmd'
fake.write_text('@echo off\n> "%~dp0invocation.txt" echo cwd=%CD%\n>> "%~dp0invocation.txt" echo keyfile=%NRO_GAME_ADMIN_KEYFILE%\n>> "%~dp0invocation.txt" echo port=%NRO_GAME_ADMIN_PORT%\n>> "%~dp0invocation.txt" echo args=%*\nexit /b 0\n',encoding='ascii')
output=powershell('start-game.ps1','-JarFile',JAR,'-JavaPath',fake)
check((SERVER/'.admin-bridge.key').exists(),'standalone launcher publishes internal key')
key=(SERVER/'.admin-bridge.key').read_text().strip()
check(len(key)==48 and key not in output,'internal secret not printed')
invocation=(FOLDER/'invocation.txt').read_text()
check(str(SERVER.resolve()) in invocation,'JVM working directory follows actual config')
check(str(JAR) in invocation and '--prepare-database' in invocation,'launcher uses selected JAR without rebuild')
check(str((SERVER/'.admin-bridge.key').resolve()) in invocation,'JVM receives the same key path as PHP')
with socket.socket() as busy:
    busy.bind(('127.0.0.1',14449));busy.listen()
    (FOLDER/'invocation.txt').unlink()
    output=powershell('start-game.ps1','-JarFile',JAR,'-JavaPath',fake,good=False)
    check('already in use' in output and not (FOLDER/'invocation.txt').exists(),'running game prevents a duplicate JVM launch')
php('unreachable')
legacy=SERVER.parent/'web';legacy.mkdir();(legacy/'.panel-key').write_text('b'*48,encoding='ascii')
check(php_key_path()==(legacy/'.panel-key').resolve(),'legacy key takes priority in PHP')
output=powershell('start-game.ps1','-JarFile',JAR,'-JavaPath',fake)
check(str((legacy/'.panel-key').resolve()) in (FOLDER/'invocation.txt').read_text(),'legacy key also takes priority in launcher')
bridge=ThreadingHTTPServer(('127.0.0.1',0),Bridge)
threading.Thread(target=bridge.serve_forever,daemon=True).start();env['NRO_GAME_ADMIN_PORT']=str(bridge.server_port)
try:
    for scenario in ('old','auth','server','success'):mode=scenario;php(scenario)
    mode='success';output=powershell('check-api.ps1','-JarFile',JAR)
    check('RUNNING operations API: OK' in output,'diagnostic checks running capabilities, not only the file on disk')
    check('b'*48 not in output,'API diagnostic never prints the shared secret')
    mode='oldcap';output=powershell('check-api.ps1',good=False)
    check('RUNNING JAR has no new operations API' in output,'running old bridge detected independently of deployed JAR')
    mode='auth';output=powershell('check-api.ps1',good=False)
    check('API replied 403' in output,'wrong internal authentication distinguished')
finally:bridge.shutdown();bridge.server_close()
print(json.dumps({'bridgeStartupChecks':len(checks),'checks':checks,'realGameStarted':False,'realDatabaseUsed':False}))
