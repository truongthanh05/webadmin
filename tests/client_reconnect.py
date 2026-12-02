"""Compile the actual four Unity transports and exercise encrypted loopback reconnects.
No saved preferences, game database or external game server are used.
"""
from pathlib import Path
import subprocess, json, tempfile

ROOT = Path(__file__).resolve().parents[2]
CLIENT = ROOT / 'NRONG_Sever/Assets/Scripts/Assembly-CSharp'
runtime = ROOT / 'webadmin_update/.runtime/ban-logout-20261202/transport'
runtime.mkdir(parents=True, exist_ok=True)
stubs = '''
using System; using System.IO; using System.Collections.Generic; using System.Text;
namespace UnityEngine { public static class Debug { public static void Log(object o) {} } }
public static class Main { public static string mainThreadName = "ui"; }
namespace TAB {
 public class MyVector { readonly List<object> list=new List<object>(); public void addElement(object o){list.Add(o);} public int size(){return list.Count;} public object elementAt(int i){return list[i];} public void removeElementAt(int i){list.RemoveAt(i);} public void removeAllElements(){list.Clear();} }
 public static class Cout { public static void LogError(string s){} }
 public static class Res { public static void outz(string s){} }
 public static class mSystem { public static long currentTimeMillis(){return DateTime.UtcNow.Ticks/10000;} }
 public static class Controller { public static bool AcceptForcedLogout(Message m){return false;} public static bool IsForcedLogout=false,isStopReadMessage=false; }
 public static class ServerListScreen { public static int testConnect; }
 public static class GameMidlet { public static string IP2; public static int PORT2; public static bool isConnect2; }
 public static class GameCanvas { public static void connect2(){} }
 public class Reader {
  readonly BinaryReader reader; public Reader(sbyte[] bytes){byte[] b=new byte[bytes.Length];Buffer.BlockCopy(bytes,0,b,0,b.Length);reader=new BinaryReader(new MemoryStream(b));}
  public sbyte readSByte(){return reader.ReadSByte();} public byte readByte(){return reader.ReadByte();}
  public int readInt(){return (readByte()<<24)|(readByte()<<16)|(readByte()<<8)|readByte();}
  public string readUTF(){int n=(readByte()<<8)|readByte();return Encoding.UTF8.GetString(reader.ReadBytes(n));}
 }
 public class Message { public sbyte command; readonly sbyte[] data; readonly Reader input;
  public Message(int c){command=(sbyte)c;} public Message(sbyte c,sbyte[] b){command=c;data=b;input=new Reader(b);}
  public sbyte[] getData(){return data;} public Reader reader(){return input;}
 }
}
'''
(runtime/'Stubs.cs').write_text(stubs.replace('TAB','Game1')+stubs[stubs.index('namespace TAB'):].replace('TAB','Game2'), encoding='utf-8')
harness = r'''
using System; using System.IO; using System.Linq; using System.Reflection; using System.Net; using System.Net.Sockets; using System.Threading; using System.Collections.Generic;
class Program {
 static int checks;
 static void Check(bool ok,string label){if(!ok)throw new Exception(label);checks++;}
 static void Wait(Func<bool> f){for(int i=0;i<300;i++){if(f())return;Thread.Sleep(10);}throw new Exception("Timeout");}
 class Handler : DispatchProxyStub { }
 static object Get(Type t,string n){return t.GetField(n,BindingFlags.Public|BindingFlags.NonPublic|BindingFlags.Static).GetValue(null);}
 static void Call(Type t,object self,string n,params object[] args){t.GetMethod(n).Invoke(self,args);}
 static byte[] Keys={3,5,7,11,17};
 static byte[] Frame(int cmd,byte[] data,ref int cursor) {
  var raw=new List<byte>{unchecked((byte)cmd),(byte)(data.Length>>8),(byte)data.Length};raw.AddRange(data);
  for(int i=0;i<raw.Count;i++){raw[i]^=Keys[cursor++%Keys.Length];}return raw.ToArray();
 }
 static void ReadExact(Stream s,byte[] bytes){int at=0;while(at<bytes.Length){int n=s.Read(bytes,at,bytes.Length-at);if(n==0)throw new IOException();at+=n;}}
 static void Handshake(TcpClient peer) {
  peer.ReceiveTimeout=3000;var s=peer.GetStream();byte[] header=new byte[3];ReadExact(s,header);Check(header[0]==229&&header[1]==0&&header[2]==0,"fresh plaintext handshake");
  var payload=new List<byte>{(byte)Keys.Length,Keys[0]};for(int i=1;i<Keys.Length;i++)payload.Add((byte)(Keys[i]^Keys[i-1]));payload.AddRange(new byte[7]);
  byte[] bytes=new byte[]{229,0,(byte)payload.Count}.Concat(payload).ToArray();s.Write(bytes,0,bytes.Length);s.Flush();
 }
 static byte[] ReadEncrypted(TcpClient peer,ref int cursor) {
  var s=peer.GetStream();byte[] header=new byte[3];ReadExact(s,header);for(int i=0;i<3;i++)header[i]^=Keys[cursor++%Keys.Length];
  int size=(header[1]<<8)|header[2];byte[] data=new byte[size];ReadExact(s,data);for(int i=0;i<size;i++)data[i]^=Keys[cursor++%Keys.Length];
  return new byte[]{header[0]}.Concat(data).ToArray();
 }
 static void Run(Type type) {
  var ns=type.Namespace;var asm=type.Assembly;var msg=asm.GetType(ns+".Message");
  object self=type.GetMethod("gI").Invoke(null,null);object handler=Activator.CreateInstance(asm.GetType(ns+".TestHandler"));Call(type,self,"setHandler",handler);
  var handlerType=handler.GetType();Func<int> errors=()=> (int)handlerType.GetField("failures").GetValue(handler);
  var listener=new TcpListener(IPAddress.Loopback,0);listener.Start();int port=((IPEndPoint)listener.LocalEndpoint).Port;
  try {
   for(int cycle=0;cycle<12;cycle++) {
    Call(type,self,"connect","127.0.0.1",port);using(var peer=listener.AcceptTcpClient()) {
     // Queue a login before the handshake completes, as a user does immediately after logout.
     Call(type,self,"sendMessage",Activator.CreateInstance(msg,new object[]{(sbyte)-29,new sbyte[]{2,4,2}}));
     Handshake(peer);Wait(()=>Get(type,"key")!=null);
     int readCursor=0;var sent=ReadEncrypted(peer,ref readCursor);Check(sent.SequenceEqual(new byte[]{227,2,4,2}),"fresh send queue and cipher cursor after reconnect");
     int cursor=0;var frame=Frame(40,new byte[]{(byte)cycle},ref cursor);peer.GetStream().Write(frame,0,frame.Length);
     var queue=Get(type,"recieveMsg");Wait(()=> (int)queue.GetType().GetMethod("size").Invoke(queue,null)==1);
     if(cycle==11) {
      Call(type,null,"update");Check((int)handlerType.GetField("messages").GetValue(handler)==1,"new connection dispatches its own game packet");
      Thread.Sleep(550);peer.Close();Wait(()=>errors()==1);Check(!(bool)Get(type,"connected"),"genuine remote disconnect still closes current session");
     } else {
      // Both stale inbound and queued outbound packets must be discarded on manual logout.
      type.GetField("getKeyComplete",BindingFlags.NonPublic|BindingFlags.Static).SetValue(null,false);
      Call(type,self,"sendMessage",Activator.CreateInstance(msg,new object[]{77}));
      Call(type,self,"close");Call(type,null,"update");
      Check((int)handlerType.GetField("messages").GetValue(handler)==0,"manual logout discards unread old game packets");
      Check(Get(type,"key")==null&&!(bool)Get(type,"getKeyComplete"),"manual logout resets encryption state");
      Check(errors()==0,"intentional close does not emit connection-loss callback");
     }
    }
   }
   Call(type,self,"close");
   // A cancelled pending connect must not later signal failure on the next connection.
   Call(type,self,"connect","127.0.0.1",port);Call(type,self,"close");
   Call(type,self,"connect","127.0.0.1",port);
   // A cancelled socket may already have reached the accept queue. Find the active handshake.
   TcpClient active=null;
   for(int n=0;n<3&&active==null;n++) {var p=listener.AcceptTcpClient();p.ReceiveTimeout=1000;try{Handshake(p);active=p;}catch(IOException){p.Close();}}
   Check(active!=null,"connection opens immediately after cancelling previous attempt");Thread.Sleep(100);
   Check((bool)Get(type,"connected")&&errors()==1,"cancelled attempt cannot kill or report failure for the new connection");
   Call(type,self,"close");active.Close();
  } finally {Call(type,self,"close");listener.Stop();}
 }
 static void Main(){try{foreach(string tab in new[]{"Game1","Game2"})foreach(string name in new[]{"Session_ME","Session_ME2"})Run(typeof(Program).Assembly.GetType(tab+"."+name));Console.WriteLine("CLIENT_RECONNECT_CHECKS="+checks);}catch(Exception e){Console.Error.WriteLine(e);Environment.Exit(1);}}
}
class DispatchProxyStub {}
'''
handler='''namespace TAB { public class TestHandler : IMessageHandler { public int failures,messages; public void onMessage(Message m){System.Threading.Interlocked.Increment(ref messages);} public void onConnectionFail(bool main){System.Threading.Interlocked.Increment(ref failures);} public void onDisconnected(bool main){System.Threading.Interlocked.Increment(ref failures);} public void onConnectOK(bool main){} } }'''
(runtime/'Harness.cs').write_text(harness+'\n'+handler.replace('TAB','Game1')+'\n'+handler.replace('TAB','Game2'),encoding='utf-8')
sources=[str(runtime/'Stubs.cs'),str(runtime/'Harness.cs')]
for tab in ('Game1','Game2'):
    sources += [str(CLIENT/tab/(name+'.cs')) for name in ('Session_ME','Session_ME2','ISession','IMessageHandler')]
exe=runtime/'Reconnect.exe'
compiler='C:/Program Files/Unity/Hub/Editor/2022.3.62f2/Editor/Data'
refs='C:/Windows/Microsoft.NET/Framework64/v4.0.30319'
args=[compiler+'/NetCoreRuntime/dotnet.exe',compiler+'/DotNetSdkRoslyn/csc.dll','/nologo','/target:exe','/out:'+str(exe),'/nostdlib+']
args += ['/reference:'+refs+'/'+name+'.dll' for name in ('mscorlib','System','System.Core')]
subprocess.run(args+sources,check=True)
subprocess.run([str(exe)],check=True,timeout=60)
