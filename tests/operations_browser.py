"""Browser -> PHP -> real Java admin bridge -> disposable MySQL; never starts the game world."""
from pathlib import Path
import os
import subprocess
import time
import urllib.request
import uuid

ROOT=Path(__file__).resolve().parents[1]
FOLDER=ROOT/'.runtime/response-tests-20261202/browser'
FOLDER.mkdir(parents=True,exist_ok=True)
test_config=(ROOT/'.runtime/test-config.properties').read_text()
assert 'database.name=nro_admin_test2' in test_config and 'database.port=13317' in test_config
config=test_config+'database.driver=org.mariadb.jdbc.Driver\ndatabase.min=1\ndatabase.max=12\ndatabase.lifetime=1800000\ndatabase.log=false\n'
(FOLDER/'Config.properties').write_text(config,encoding='ascii')
(FOLDER/'bridge.key').write_text('a'*48,encoding='ascii')
env=os.environ.copy()
env.update(NRO_PANEL_PORT='18790',NRO_ADMIN_CONFIG=str(FOLDER/'Config.properties'),
    NRO_ADMIN_RUNTIME=str(FOLDER/('sessions-'+uuid.uuid4().hex)),NRO_GAME_ADMIN_KEYFILE=str(FOLDER/'bridge.key'),NRO_GAME_ADMIN_PORT='18788',NRO_TEST_OPERATIONS='1',NRO_TEST_RESPONSES='1',NRO_ADMIN_PUBLIC_URL='')
env.pop('NRO_ADMIN_KEY_DIR',None)
env.pop('NRO_TEST_LIVE_GIVE',None)
classpath=str(ROOT.parent/'NRONG_source/outputs/nm_td_v2/SRC_NRO-power-v2.jar')+';'+str(ROOT/'.runtime/response-tests-20261202/classes')+';'+str(ROOT.parent/'NRONG_source/SRC_NRO/lib/*')
java_log=(FOLDER/'java.log').open('w')
php_log=(FOLDER/'php.log').open('w')
java=None;php=None
try:
    java=subprocess.Popen([r'C:\Program Files\Java\jdk-17\bin\java.exe','-cp',classpath,'server.AdminOperationsTest','--serve'],cwd=FOLDER,env=env,stdout=java_log,stderr=java_log,creationflags=subprocess.CREATE_NO_WINDOW)
    for attempt in range(200):
        if java.poll() is not None:raise RuntimeError('Java fixture failed; inspect private java.log')
        if 'OPERATIONS_BROWSER_READY' in (FOLDER/'java.log').read_text(errors='replace'):break
        time.sleep(.1)
    else:raise RuntimeError('Java fixture did not start')
    php=subprocess.Popen(['php','-d','display_errors=0','-S','127.0.0.1:18790','-t',str(ROOT/'public'),str(ROOT/'router.php')],cwd=ROOT,env=env,stdout=php_log,stderr=php_log,creationflags=subprocess.CREATE_NO_WINDOW)
    for attempt in range(100):
        if php.poll() is not None:raise RuntimeError('PHP fixture failed to start')
        try:urllib.request.urlopen('http://127.0.0.1:18790/',timeout=1);break
        except Exception:time.sleep(.1)
    subprocess.run(['python',str(ROOT/'tests/browser.py')],env=env,check=True)
finally:
    for process in (php,java):
        if process and process.poll() is None:process.terminate();process.wait(timeout=15)
    java_log.close();php_log.close()
