"""Check the PHP live-grant path using local TCP/HTTP fixtures; never connects to the game."""
from pathlib import Path
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import os
import socket
import subprocess
import tempfile
import threading
import shutil

ROOT=Path(__file__).resolve().parents[1]
folder=Path(tempfile.mkdtemp(prefix='live-bridge-',dir=ROOT/'.runtime'))
key='a'*48
(folder/'bridge.key').write_text(key)
requests=[];receipts={}
class Bridge(BaseHTTPRequestHandler):
    def log_message(self,*args):pass
    def do_POST(self):
        if self.path!='/items/give' or self.headers.get('X-Nro-Panel-Key')!=key or self.headers.get('X-Nro-Database')!='bridge_test':
            self.send_error(403);return
        body=json.loads(self.rfile.read(int(self.headers['Content-Length'])));requests.append(body)
        assert self.headers.get('X-Nro-Game-Port')==str(game.getsockname()[1])
        rid=body['requestId'];number=int(rid[-12:]);status=200
        if number==3:status=404;result={'error':'missing API'}
        elif number==5:status=503;result={'error':'fixture database failure'}
        elif rid in receipts and receipts[rid]!=body:status=409;result={'error':'request content differs'}
        else:
            receipts[rid]=body
            state={4:'queued',6:'failed'}.get(number,'applied')
            result={'requestId':rid,'deliveryState':state,'message':state}
        encoded=json.dumps(result).encode();self.send_response(status);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(encoded)));self.end_headers();self.wfile.write(encoded)

game=socket.socket();game.bind(('127.0.0.1',0));game.listen();game.settimeout(.2)
stop=threading.Event()
def accept():
    while not stop.is_set():
        try: connection,_=game.accept();connection.close()
        except socket.timeout:pass
        except OSError:return
threading.Thread(target=accept,daemon=True).start()
bridge=ThreadingHTTPServer(('127.0.0.1',0),Bridge)
threading.Thread(target=bridge.serve_forever,daemon=True).start()
try:
    env=os.environ.copy();env.update(NRO_GAME_ADMIN_PORT=str(bridge.server_port),NRO_GAME_ADMIN_KEYFILE=str(folder/'bridge.key'),NRO_ADMIN_RUNTIME=str(folder))
    result=subprocess.run(['php',str(ROOT/'tests/live_give.php'),str(game.getsockname()[1])],env=env,capture_output=True,text=True,check=True)
    print(result.stdout)
    assert requests[0]['options']==[[50,10],[77,5]],'multiple custom options lost'
    assert receipts['00000000-0000-4000-8000-000000000007']['options']==[[50,25]],'defaults lost'
    print(json.dumps({'forwardedRequests':len(requests),'multipleOptions':'passed','defaults':'passed','directSqlFallback':'not used'}))
finally:
    bridge.shutdown();bridge.server_close();stop.set();game.close()
    assert folder.resolve().parent==(ROOT/'.runtime').resolve() and folder.name.startswith('live-bridge-')
    shutil.rmtree(folder)
