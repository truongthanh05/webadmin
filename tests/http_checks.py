"""HTTP checks for two independent users and local ngrok proxy headers; no database required."""
from pathlib import Path
import argparse
import http.client
import http.cookies
import json
import re
import urllib.parse

parser=argparse.ArgumentParser()
parser.add_argument('--key-dir',required=True,type=Path)
parser.add_argument('--port',type=int,default=18790)
args=parser.parse_args()
keys=[(args.key_dir / ('.panel-key-'+str(i))).read_text().strip() for i in [1,2]]
PUBLIC='https://test-admin.ngrok-free.app'
LOCAL='http://127.0.0.1:'+str(args.port)
checks=[]
def check(value,label):
    assert value,label
    checks.append(label)

class Browser:
    def __init__(self,public=False,rewrite=False):
        self.public=public;self.rewrite=rewrite;self.cookie='';self.csrf='';self.last_headers={}
    def request(self,path,body=None,origin=None,csrf=True,extra=None):
        headers={'Host':urllib.parse.urlparse(PUBLIC if self.public and not self.rewrite else LOCAL).netloc}
        if self.rewrite:
            headers.update({'X-Forwarded-Host':urllib.parse.urlparse(PUBLIC).netloc,'X-Forwarded-Proto':'http, https'})
        if self.cookie:headers['Cookie']=self.cookie
        if body is not None:
            headers['Origin']=origin if origin is not None else (PUBLIC if self.public else LOCAL)
            headers['Content-Type']='application/x-www-form-urlencoded' if path=='/login' else 'application/json'
            if csrf:headers['X-Panel-CSRF']=self.csrf
        if extra:headers.update(extra)
        conn=http.client.HTTPConnection('127.0.0.1',args.port,timeout=10)
        conn.request('POST' if body is not None else 'GET',path,body=body,headers=headers)
        response=conn.getresponse();self.last_headers=dict(response.getheaders())
        cookies=response.getheader('Set-Cookie')
        if cookies:
            parsed=http.cookies.SimpleCookie();parsed.load(cookies)
            if 'nro_admin_update' in parsed:self.cookie='nro_admin_update='+parsed['nro_admin_update'].value
        status=response.status;text=response.read().decode();conn.close()
        return status,text
    def login(self,key):
        status,text=self.request('/login',urllib.parse.urlencode({'key':key}).encode())
        if status==303:status,text=self.request('/')
        found=re.search(r'name="panel-csrf" content="([^"]+)"',text)
        self.csrf=found[1] if found else ''
        return bool(found),text
    def heartbeat(self,**options):return self.request('/api/auth/heartbeat',b'{}',**options)
    def logout(self):return self.request('/api/logout',b'{}')

a,b,c=Browser(),Browser(),Browser()
check(a.request('/api/tables')[0]==401,'API rejects unauthenticated client')
check('name="key2"' not in a.request('/')[1],'login has one key field')
check(not c.login('0'*48)[0],'wrong key rejected')
check(a.login(keys[0])[0],'user one signs in using key one alone')
check(not c.login(keys[0])[0],'key one blocked in a second browser')
check(json.loads(a.heartbeat()[1])['user']==1,'failed competing login preserves owner')
check(b.login(keys[1])[0],'user two signs in using key two alone')
check(json.loads(b.heartbeat()[1])['user']==2,'both users can be active concurrently')
check(not c.login(keys[1])[0],'key two also limited to one browser')
check(a.heartbeat(csrf=False)[0]==403,'missing CSRF rejected')
check(a.heartbeat(origin='https://evil.test')[0]==403,'foreign origin rejected')
for path in ['/.panel-key-1','/.panel-key-2','/.runtime/key-leases.json','/AdminAuth.php']:
    check(a.request(path)[0]==404,'private file blocked: '+path)
check(a.logout()[0]==200,'user one logout succeeds')
check(a.heartbeat()[0]==401,'logout invalidates old session')
check(b.heartbeat()[0]==200,'user one logout does not affect user two')
public=Browser(public=True)
check(public.login(keys[0])[0],'public ngrok host and HTTPS origin can sign in')
# The proxy speaks plain HTTP locally; emulate a browser forwarding its HTTPS cookie to it.
check(public.heartbeat()[0]==200,'HTTPS public session works through local proxy')
public.request('/')
rewritten=Browser(public=True,rewrite=True);rewritten.cookie=public.cookie;rewritten.csrf=public.csrf
check(rewritten.heartbeat()[0]==200,'host rewrite with forwarded headers preserves session')
check(rewritten.heartbeat(extra={'X-Forwarded-Host':'evil.test'})[0]==403,'forged forwarded host rejected')
check(public.heartbeat(origin=LOCAL)[0]==403,'public host rejects local origin')
check(public.request('/',extra={'Host':'evil.test'})[0]==403,'unconfigured host rejected')
check(public.logout()[0]==200,'public logout releases key')
check(c.login(keys[0])[0],'key one is available after public logout')
check(c.logout()[0]==200 and b.logout()[0]==200,'both independent keys released')
# Capture login's response before its redirect to verify Secure on public cookies.
secure=Browser(public=True)
status,_=secure.request('/login',urllib.parse.urlencode({'key':keys[0]}).encode())
check('secure' in secure.last_headers.get('Set-Cookie','').lower(),'public session cookie has Secure flag')
_,html=secure.request('/');secure.csrf=re.search(r'name="panel-csrf" content="([^"]+)"',html)[1]
secure.logout()
print(json.dumps({'passed':len(checks),'checks':checks},indent=2))
