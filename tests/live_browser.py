"""Run browser checks with a fake online game bridge and the disposable test schema only."""
from pathlib import Path
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import os
import socket
import subprocess
import threading
import time
import urllib.request
import shutil
import uuid

ROOT=Path(__file__).resolve().parents[1]
folder=ROOT/'.runtime/grant-tests/browser'
folder.mkdir(parents=True,exist_ok=True)
key='a'*48;(folder/'bridge.key').write_text(key)
config=(ROOT/'.runtime/test-config.properties').read_text()
assert 'database.name=nro_admin_test2' in config and 'database.port=13317' in config,'Refusing non-test database'
game=socket.socket();game.bind(('127.0.0.1',0));game.listen();game.settimeout(.2)
port=game.getsockname()[1]
config=config.replace('server.port=14449','server.port='+str(port));(folder/'Config.properties').write_text(config)
fixture=folder/'fixture.php'
fixture.write_text("<?php $d=new PDO('mysql:host=127.0.0.1;port=13317;dbname=nro_admin_test2;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$d->exec(\"INSERT INTO item_option_template(id,NAME) VALUES(77,'Test HP') ON DUPLICATE KEY UPDATE id=id\");",encoding='utf-8')
subprocess.run(['php',str(fixture)],check=True)
stopped=threading.Event();grants=[]
def accept():
    while not stopped.is_set():
        try:c,_=game.accept();c.close()
        except socket.timeout:pass
        except OSError:return
threading.Thread(target=accept,daemon=True).start()
class Bridge(BaseHTTPRequestHandler):
    def log_message(self,*args):pass
    def send(self,status,result):
        body=json.dumps(result).encode();self.send_response(status);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body)
    def do_GET(self):
        if self.path.startswith('/item-grants?'):self.send(200,{'grants':grants})
        else:self.send(404,{'error':'offline read fixture'})
    def do_POST(self):
        assert self.path=='/items/give' and self.headers.get('X-Nro-Panel-Key')==key
        body=json.loads(self.rfile.read(int(self.headers['Content-Length'])))
        assert body['id']==200 and body['templateId']==1001 and body['options']==[[50,10],[77,5]]
        assert not grants,'Duplicate browser submit reached bridge'
        receipt=body|{'deliveryState':'applied','message':'Test applied'};grants.append(receipt);self.send(200,receipt)
bridge=ThreadingHTTPServer(('127.0.0.1',0),Bridge)
threading.Thread(target=bridge.serve_forever,daemon=True).start()
env=os.environ.copy();env.update(NRO_PANEL_PORT='18790',NRO_ADMIN_CONFIG=str(folder/'Config.properties'),NRO_ADMIN_RUNTIME=str(folder/('session-'+uuid.uuid4().hex)),NRO_GAME_ADMIN_KEYFILE=str(folder/'bridge.key'),NRO_GAME_ADMIN_PORT=str(bridge.server_port),NRO_TEST_LIVE_GIVE='1')
env.pop('NRO_ADMIN_KEY_DIR',None);env['NRO_ADMIN_PUBLIC_URL']=''
log=(folder/'php.log').open('w')
php=subprocess.Popen(['php','-d','display_errors=0','-S','127.0.0.1:18790','-t',str(ROOT/'public'),str(ROOT/'router.php')],env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
try:
    for i in range(50):
        if php.poll() is not None:raise RuntimeError('Test PHP server failed to start')
        try:urllib.request.urlopen('http://127.0.0.1:18790/',timeout=1);break
        except Exception:time.sleep(.1)
    subprocess.run(['python',str(ROOT/'tests/browser.py')],env=env,check=True)
    assert len(grants)==1,'Expected exactly one grant from double submit'
    print(json.dumps({'submittedGrants':len(grants),'database':'isolated nro_admin_test2'}))
finally:
    php.terminate();php.wait(timeout=10);log.close();bridge.shutdown();bridge.server_close();stopped.set();game.close()
