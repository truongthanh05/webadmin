"""Prove PHP recovers after a real timeout or empty response; SQLite and local HTTP only."""
from pathlib import Path
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
import json,os,socket,sqlite3,subprocess,threading,time,uuid
ROOT=Path(__file__).resolve().parents[1]
FOLDER=ROOT/'.runtime'/('response-receipts-'+uuid.uuid4().hex);FOLDER.mkdir(parents=True)
DB=FOLDER/'fixture.sqlite';calls=[]
with sqlite3.connect(DB) as db:
    db.executescript('''CREATE TABLE item_template(id INTEGER PRIMARY KEY,TYPE INTEGER,NAME TEXT,description TEXT,gender INTEGER,icon_id INTEGER,part INTEGER,power_require INTEGER);
    INSERT INTO item_template VALUES(1001,5,'Fixture','',3,10,0,0);
    CREATE TABLE item_template_option(template_id INTEGER,option_id INTEGER,param INTEGER,sort_order INTEGER);
    CREATE TABLE item_option_template(id INTEGER,name TEXT);INSERT INTO item_option_template VALUES(50,'damage');
    CREATE TABLE admin_item_grants(request_id TEXT PRIMARY KEY,player_id INTEGER,payload TEXT,status TEXT,result TEXT,error TEXT);
    CREATE TABLE admin_operation_receipts(request_id TEXT PRIMARY KEY,kind TEXT,status TEXT,result TEXT,error TEXT);''')
class Bridge(BaseHTTPRequestHandler):
    def log_message(self,*args):pass
    def do_POST(self):
        body=json.loads(self.rfile.read(int(self.headers['Content-Length'])));calls.append(self.path)
        with sqlite3.connect(DB) as db:
            if self.path=='/items/give':
                db.execute('INSERT INTO admin_item_grants VALUES(?,?,?,?,?,?)',(body['requestId'],body['id'],json.dumps(body),'applied',None,None))
            elif self.path=='/admin/account':
                assert body['id']==100 and body['ban']==1 and body['active']==1
                db.execute('INSERT INTO admin_operation_receipts VALUES(?,?,?,?,?)',(body['requestId'],'account','completed',json.dumps({'kicked':1,'message':'ban completed'}),None))
            else:
                db.execute('INSERT INTO admin_operation_receipts VALUES(?,?,?,?,?)',(body['requestId'],'maintenance','completed',json.dumps({'maintenance':True,'maintenanceUntil':1770000000000,'kicked':3}),None))
        if self.path=='/items/give':time.sleep(5.6)
        encoded=b'{}' if self.path=='/items/give' else b''
        try:self.send_response(200);self.send_header('Content-Length',str(len(encoded)));self.end_headers();self.wfile.write(encoded)
        except (BrokenPipeError,ConnectionResetError,ConnectionAbortedError):pass
game=socket.socket();game.bind(('127.0.0.1',0));game.listen();game.settimeout(.2);stop=threading.Event()
def accept():
    while not stop.is_set():
        try:peer,_=game.accept();peer.close()
        except socket.timeout:pass
        except OSError:return
threading.Thread(target=accept,daemon=True).start()
bridge=ThreadingHTTPServer(('127.0.0.1',0),Bridge);threading.Thread(target=bridge.serve_forever,daemon=True).start()
(FOLDER/'bridge.key').write_text('a'*48)
env=os.environ.copy();env.update(NRO_RESPONSE_SQLITE=str(DB),NRO_GAME_ADMIN_KEYFILE=str(FOLDER/'bridge.key'),NRO_GAME_ADMIN_PORT=str(bridge.server_port),NRO_ADMIN_RUNTIME=str(FOLDER))
try:
    result=subprocess.run(['php',str(ROOT/'tests/response_receipts.php'),str(game.getsockname()[1])],env=env,capture_output=True,text=True,check=True)
    print(result.stdout)
    assert calls==['/items/give','/admin/maintenance','/admin/account'],'A response retry must never resend a mutation automatically'
    print(json.dumps({'mutationPosts':len(calls),'automaticDuplicatePosts':0,'realDatabaseUsed':False}))
finally:bridge.shutdown();bridge.server_close();stop.set();game.close()
