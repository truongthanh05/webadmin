"""Headless smoke test against the isolated PHP/MySQL test server on port 18790."""
from pathlib import Path
import base64
import json
import subprocess
import time
import urllib.request
import websocket
import uuid
import os

ROOT = Path(__file__).resolve().parents[1]
URL = 'http://127.0.0.1:18790'
OUT = ROOT / '.runtime' / 'screenshots'
OUT.mkdir(parents=True, exist_ok=True)
chrome = Path(r'C:\Program Files\Google\Chrome\Application\chrome.exe')
if not chrome.is_file():
    chrome = Path(r'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe')
profile = ROOT / '.runtime' / ('browser-profile-' + uuid.uuid4().hex)
profile.mkdir()
browser_log = (profile / 'browser-stderr.log').open('w')
process = subprocess.Popen([str(chrome), '--headless=new', '--disable-gpu', '--no-first-run',
    '--remote-debugging-port=0', '--remote-allow-origins=http://127.0.0.1',
    '--user-data-dir=' + str(profile), 'about:blank'],
    stdout=subprocess.DEVNULL, stderr=browser_log, creationflags=subprocess.CREATE_NO_WINDOW)
ws = None
counter = 0
errors = []
try:
    for attempt in range(500):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            targets = json.load(urllib.request.urlopen('http://127.0.0.1:' + port + '/json', timeout=1))
            target = next(t for t in targets if t['type'] == 'page')
            break
        except Exception:
            time.sleep(.1)
    else:
        raise RuntimeError('Headless browser did not start')
    ws = websocket.create_connection(target['webSocketDebuggerUrl'], timeout=20, origin='http://127.0.0.1')

    def call(method, params=None):
        global counter
        counter += 1
        current = counter
        ws.send(json.dumps({'id': current, 'method': method, 'params': params or {}}))
        while True:
            event = json.loads(ws.recv())
            if event.get('method') == 'Runtime.exceptionThrown': errors.append(event['params'])
            if event.get('id') == current:
                if 'error' in event: raise RuntimeError(event['error'])
                return event.get('result', {})

    def evaluate(expression):
        result = call('Runtime.evaluate', {'expression': expression, 'awaitPromise': True, 'returnByValue': True})
        if 'exceptionDetails' in result: raise RuntimeError(result['exceptionDetails'])
        return result.get('result', {}).get('value')

    def wait(expression):
        for attempt in range(100):
            if evaluate(expression): return
            time.sleep(.1)
        details = evaluate("JSON.stringify({giveError:document.getElementById('give-error')?.textContent,notice:document.getElementById('notice')?.textContent})")
        raise RuntimeError('Timed out: ' + expression + ' ' + str(details) + ' ' + json.dumps(errors,ensure_ascii=True))

    def screenshot(name):
        data = call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': False})['data']
        (OUT / name).write_bytes(base64.b64decode(data))

    call('Runtime.enable'); call('Page.enable')
    call('Emulation.setDeviceMetricsOverride', {'width': 1440, 'height': 1050, 'deviceScaleFactor': 1, 'mobile': False})
    call('Page.navigate', {'url': URL})
    wait("!!document.querySelector('[name=key]')")
    screenshot('login.png')
    keys = [(ROOT / '.panel-key-1').read_text().strip()]
    # Values stay inside this process; never log keys or browser cookie data.
    evaluate("document.querySelector('[name=key]').value=" + json.dumps(keys[0]) + ";document.querySelector('.login form').submit()")
    wait("!!document.getElementById('dashboard-kpis') && document.getElementById('dashboard-kpis').children.length===8")
    if os.getenv('NRO_TEST_OPERATIONS') == '1':
        assert int(evaluate("document.getElementById('dashboard-table-count').textContent")) >= 65
    else:
        assert evaluate("document.getElementById('dashboard-table-count').textContent") == '65'
    assert evaluate("document.getElementById('notice').hidden"), evaluate("document.getElementById('notice').textContent")
    screenshot('dashboard.png')
    if os.getenv('NRO_TEST_OPERATIONS') == '1':
        if os.getenv('NRO_TEST_RESPONSES') == '1':
            evaluate("""window.responseDropPaths = new Set(['/api/player/give','/api/operations/maintenance','/api/operations/notice','/api/accounts/edit','/api/operations/security/review','/api/operations/security/policy']);
            window.responseDrops = 0; window.givePostCount = 0; const responseFetch = window.fetch;
            window.fetch = async function(url, options) {
              const path = String(url); if (path === '/api/player/give' && options?.method === 'POST') window.givePostCount++;
              const response = await responseFetch(url,options);
              if (options?.method === 'POST' && responseDropPaths.has(path)) {
                responseDropPaths.delete(path); responseDrops++; await response.text(); return new Response('',{status:200});
              }
              return response;
            };""")
            evaluate("activateView('accounts');readPlayer(200)")
            wait("state.player?.id===200")
            evaluate("document.getElementById('give-item').click()")
            wait("document.getElementById('give-dialog').open")
            evaluate("document.querySelector('#give-form [name=templateId]').value='1001';document.querySelector('#give-form [name=quantity]').value='1';document.getElementById('give-form').requestSubmit();document.getElementById('give-form').requestSubmit()")
            wait("!document.getElementById('give-dialog').open")
            wait("document.getElementById('grant-history').textContent.includes('Đã nhận')")
            assert evaluate('givePostCount') == 1, 'Lost response must not duplicate item submission'
            assert evaluate("document.getElementById('notice').hidden || !document.getElementById('notice').classList.contains('error')")
            screenshot('response-recovered-grant.png')
            evaluate("api('accounts?q=100').then(({accounts})=>openAccount(accounts.find(a=>Number(a.id)===100)))")
            wait("document.getElementById('account-dialog').open")
            evaluate("document.querySelector('#account-form [name=ban]').checked=true;document.getElementById('account-form').requestSubmit()")
            wait("!document.getElementById('account-dialog').open")
            assert evaluate("document.getElementById('notice').hidden || !document.getElementById('notice').classList.contains('error')"), 'Completed ban cannot display a false error'
            screenshot('response-recovered-ban.png')
        evaluate("window.confirm=()=>true; document.querySelector('[data-view=control]').click()")
        wait("document.getElementById('maintenance-state').textContent.includes('SERVER ĐANG MỞ')")
        evaluate("document.querySelector('#quick-ban-form [name=id]').value='100';document.querySelector('#quick-ban-form [name=ban]').value='0';document.getElementById('quick-ban-form').requestSubmit()")
        wait("document.getElementById('notice').textContent.includes('Đã lưu tài khoản')")
        evaluate("document.querySelector('#notice-form [name=message]').value='Test notice';document.getElementById('notice-form').requestSubmit()")
        wait("document.getElementById('notice-result').textContent.includes('Không có người nhận')")
        evaluate("document.querySelector('#maintenance-form [name=minutes]').value='1';document.getElementById('maintenance-form').requestSubmit()")
        wait("document.getElementById('maintenance-state').textContent.includes('ĐANG BẢO TRÌ') && document.getElementById('notice').textContent.includes('Đã bật bảo trì')")
        screenshot('operations-maintenance.png')
        evaluate("document.getElementById('maintenance-open').click()")
        wait("document.getElementById('maintenance-state').textContent.includes('SERVER ĐANG MỞ')")
        evaluate("document.querySelector('[data-view=mobs]').click()")
        wait("document.querySelectorAll('#mob-rows button').length>0")
        evaluate("document.querySelector('#mob-rows button').click()")
        wait("document.getElementById('mob-dialog').open")
        evaluate("document.querySelector('#mob-form [name=hp]').value='77777';document.getElementById('mob-form').requestSubmit()")
        wait("!document.getElementById('mob-dialog').open")
        wait("document.getElementById('mob-rows').textContent.includes('77.777')")
        screenshot('operations-mobs.png')
        evaluate("document.querySelector('[data-view=giftcodes]').click()")
        wait("document.getElementById('giftcode-rows').children.length>0")
        evaluate("document.getElementById('giftcode-new').click()")
        wait("document.getElementById('giftcode-dialog').open")
        code='OPS_BROWSER_'+str(time.time_ns())
        evaluate("document.querySelector('#giftcode-form [name=code]').value="+json.dumps(code)+";document.querySelector('#giftcode-form [name=state]').value='active';addGiftReward({id:1001,quantity:1,options:[{id:50,param:10}]});document.getElementById('giftcode-form').requestSubmit();document.getElementById('giftcode-form').requestSubmit()")
        wait("!document.getElementById('giftcode-dialog').open")
        wait("document.getElementById('giftcode-rows').textContent.includes("+json.dumps(code)+")")
        assert evaluate("operationState.codes.filter(c=>c.code==="+json.dumps(code)+").length") == 1
        evaluate("document.querySelector('#giftcode-rows button').click()")
        wait("document.getElementById('giftcode-dialog').open")
        evaluate("document.querySelector('#giftcode-form [name=state]').value='paused';document.getElementById('giftcode-form').requestSubmit()")
        wait("!document.getElementById('giftcode-dialog').open")
        wait("document.getElementById('giftcode-rows').textContent.includes('Tạm dừng')")
        screenshot('operations-giftcodes.png')
        evaluate("document.querySelector('[data-view=security]').click()")
        evaluate("document.querySelector('#security-search [name=q]').value='203.0.113.78';document.getElementById('security-search').requestSubmit()")
        wait("document.querySelectorAll('#security-cases button').length>0 && document.getElementById('security-cases').textContent.includes('203.0.113.78')")
        evaluate("document.querySelector('#security-cases button').click()")
        wait("document.getElementById('security-dialog').open")
        assert evaluate("document.querySelector('#security-review-form [name=action] option[value=ban]').disabled"), 'Account-only option requires a real account ID'
        assert evaluate("!document.querySelector('#security-review-form [name=action] option[value=ip-white]').disabled && !document.querySelector('#security-review-form [name=action] option[value=ip-black]').disabled"), 'Whitelist and blacklist options work without an account ID'
        assert evaluate("!document.querySelector('#security-review-form [name=action] option[value=ip-limits]').disabled"), 'IP action must work for blocked registration without an account'
        evaluate("document.querySelector('#security-review-form [name=action]').value='ip-white';updateReviewAction();document.querySelector('#security-review-form [name=mode]').value='white';document.querySelector('#security-review-form [name=mode]').dispatchEvent(new Event('change'));document.querySelector('#security-review-form [name=note]').value='Browser reviewed';document.getElementById('security-review-form').requestSubmit()")
        wait("!document.getElementById('security-dialog').open")
        evaluate("document.querySelector('#security-search [name=state]').value='resolved';document.getElementById('security-search').requestSubmit()")
        wait("document.getElementById('security-cases').textContent.includes('Browser reviewed')")
        screenshot('operations-security.png')
        assert evaluate("api('operations/security?ip=203.0.113.78').then(d=>d.policy.mode)")=='white', 'Review actually whitelists the IP, not just its case label'
        evaluate("editIpPolicy('203.0.113.78',{mode:'custom',maxAccounts:10,maxRegistrations:9,maxOnline:10,until:0});document.getElementById('ip-policy-form').requestSubmit()")
        wait("!document.querySelector('#ip-policy-form button.primary').disabled && document.getElementById('ip-policy-error').textContent.includes('Đã lưu')")
        actual=evaluate("api('operations/security?ip=203.0.113.78').then(d=>d.policy)")
        assert actual['maxAccounts']==10 and actual['maxRegistrations']==9 and actual['maxOnline']==10
        evaluate("document.querySelector('#ip-policy-form [name=mode]').value='black';document.querySelector('#ip-policy-form [name=mode]').dispatchEvent(new Event('change'));document.getElementById('ip-policy-form').requestSubmit()")
        wait("!document.querySelector('#ip-policy-form button.primary').disabled && document.getElementById('security-policies').textContent.includes('Blacklist')")
        assert evaluate("api('operations/security?ip=203.0.113.78').then(d=>d.policy.mode)")=='black'
        evaluate("document.querySelector('#ip-policy-form [name=mode]').value='white';document.querySelector('#ip-policy-form [name=mode]').dispatchEvent(new Event('change'));document.getElementById('ip-policy-form').requestSubmit()")
        wait("!document.querySelector('#ip-policy-form button.primary').disabled && document.getElementById('security-policies').textContent.includes('Whitelist')")
        evaluate("readSecurity('203.0.113.77')")
        wait("document.querySelectorAll('#security-activity button').length>0")
        evaluate("document.querySelector('#security-activity button').click()")
        wait("document.getElementById('security-activity').textContent.includes('Mở khóa tài khoản')")
        evaluate("document.querySelector('#security-activity button').click()")
        wait("!document.getElementById('security-activity').textContent.includes('Mở khóa tài khoản')")

        evaluate("document.querySelector('#security-cases button').click()")
        wait("document.getElementById('security-dialog').open")
        evaluate("document.getElementById('security-review-form').requestSubmit()")
        wait("!document.getElementById('security-dialog').open")
        evaluate("document.querySelector('#security-search [name=state]').value='new';document.getElementById('security-search').requestSubmit()")
        wait("document.getElementById('security-cases').textContent.includes('Browser reviewed')")
        call('Emulation.setDeviceMetricsOverride', {'width':390,'height':844,'deviceScaleFactor':1,'mobile':True})
        assert evaluate("document.documentElement.scrollWidth<=document.documentElement.clientWidth"), 'Operations mobile overflow'
        screenshot('operations-mobile.png')
        evaluate("api('logout', {})")
        assert not errors, json.dumps(errors,ensure_ascii=True)
        if os.getenv('NRO_TEST_RESPONSES') == '1':
            assert evaluate('responseDrops') == 6, 'All six mutation responses should be lost and reconciled'
        print(json.dumps({'operationsBrowser':'passed','javascriptErrors':len(errors),'views':5,'screenshots':6,'lostResponsesRecovered':6 if os.getenv('NRO_TEST_RESPONSES') == '1' else 0}))
        raise SystemExit(0)
    if os.getenv('NRO_TEST_LIVE_GIVE') == '1':
        wait("state.gameRunning===true")
        evaluate("activateView('accounts');readPlayer(200)")
        wait("state.player?.id===200")
        assert evaluate("!document.getElementById('give-item').disabled"), 'Give button disabled while server running'
        evaluate("document.getElementById('give-item').click()")
        wait("document.getElementById('give-dialog').open")
        assert evaluate("document.getElementById('give-mode-note').textContent.includes('Không cần đăng xuất')")
        evaluate("document.querySelector('#give-form [name=templateId]').value='1001';document.querySelector('#give-form [name=quantity]').value='1';document.querySelector('#give-form [name=options]').value='50:10,77:5';document.getElementById('give-form').requestSubmit();document.getElementById('give-form').requestSubmit()")
        wait("!document.getElementById('give-dialog').open")
        wait("document.getElementById('grant-history').textContent.includes('Đã nhận')")
        screenshot('live-grant.png')
        evaluate("api('logout', {})")
        assert not errors, json.dumps(errors, ensure_ascii=True)
        print(json.dumps({'liveGiveBrowser':'passed','javascriptErrors':len(errors),'buttonEnabledWhileRunning':True,'history':'applied'}))
        raise SystemExit(0)
    evaluate("document.querySelector('[data-view=accounts]').click()")
    wait("document.querySelectorAll('#account-rows button').length>0")
    assert evaluate("!document.getElementById('accounts').hidden")
    evaluate("openTable('item_template')")
    wait("document.getElementById('db-table-title').textContent==='Mẫu item & cải trang'")
    wait("document.querySelectorAll('#db-rows button').length===2")
    screenshot('database.png')
    evaluate("document.querySelector('#db-rows button').click()")
    wait("document.getElementById('record-dialog').open")
    assert evaluate("document.getElementById('record-fields').children.length") == 15
    screenshot('item-editor.png')
    changed_name = 'Browser test ' + str(time.time_ns())
    evaluate("workspace.fields.get('NAME').input.value=" + json.dumps(changed_name) + ";document.getElementById('record-confirm').value='item_template';document.getElementById('record-form').requestSubmit()")
    wait("!document.getElementById('record-dialog').open")
    wait("document.getElementById('db-rows').textContent.includes(" + json.dumps(changed_name) + ")")
    evaluate("activateView('accounts');readPlayer(200)")
    wait("state.player?.id===200")
    evaluate("document.getElementById('give-item').click()")
    wait("document.getElementById('give-dialog').open")
    evaluate("document.querySelector('#give-form [name=templateId]').value='1001';document.querySelector('#give-form [name=quantity]').value='3';document.getElementById('give-form').requestSubmit()")
    wait("!document.getElementById('give-dialog').open")
    wait("state.player.items.some(item=>item.quantity===3)")
    call('Emulation.setDeviceMetricsOverride', {'width': 390, 'height': 844, 'deviceScaleFactor': 1, 'mobile': True})
    evaluate("activateView('dashboard')")
    screenshot('mobile.png')
    assert evaluate("document.documentElement.scrollWidth<=document.documentElement.clientWidth"), 'Mobile layout overflows'
    evaluate("api('logout', {})")
    assert not errors, json.dumps(errors, ensure_ascii=True)
    print(json.dumps({'browser': 'passed', 'javascriptErrors': len(errors), 'screenshots': 5}))
finally:
    if ws:
        try: call('Browser.close')
        except Exception: pass
        ws.close()
    try: process.wait(timeout=10)
    except subprocess.TimeoutExpired: process.terminate(); process.wait(timeout=10)
    browser_log.close()
