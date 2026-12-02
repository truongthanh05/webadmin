"""Execute the real login and Play New handlers with a deliberately pending connection."""
from pathlib import Path
import subprocess
ROOT=Path(__file__).resolve().parents[2]
CLIENT=ROOT/'NRONG_Sever/Assets/Scripts/Assembly-CSharp'
OUT=ROOT/'webadmin_update/.runtime/ban-logout-20261202/login-flow'
OUT.mkdir(parents=True,exist_ok=True)

def method(source,signature):
    start=source.index(signature);brace=source.index('{',start);depth=1;at=brace+1
    while depth:
        if source[at]=='{':depth+=1
        elif source[at]=='}':depth-=1
        at+=1
    return source[start:at]

template=r'''
namespace TAB {
 public static class Events { public static System.Collections.Generic.List<string> all=new System.Collections.Generic.List<string>(); public static int waits,errors,checks; public static void Check(bool b){if(!b)throw new System.Exception("TAB login flow: "+string.Join(",",all));checks++;} public static void Reset(){all.Clear();waits=errors=0;Session_ME.connected=Session_ME.connecting=false;} }
 public class Session_ME { static Session_ME me=new Session_ME();public static Session_ME gI(){return me;}public static bool connected,connecting;public bool isConnected(){return connected;}public void connect(string h,int p){connecting=true;Events.all.Add("connect");} }
 public static class GameMidlet { public static string IP="127.0.0.1",VERSION="2.4.8";public static int PORT=14449; }
 public static class Rms { public static System.Collections.Generic.Dictionary<string,string> data=new System.Collections.Generic.Dictionary<string,string>();public static string loadRMSString(string k){string v;return data.TryGetValue(k,out v)?v:null;} }
 public static class mSystem { public static long currentTimeMillis(){return 1;} }
 public static class mResources { public static string maychutathoacmatsong="offline",PLEASEWAIT="wait"; }
 public static class ModFunc { public static bool isAutoLogin,dangLogin; }
 public static class Controller { public static bool isDisconnected,isConnectionFail; }
 public class Field { public bool isFocus;public object cmdClear; }
 public class LoginScr { public bool isLogin2; public int focus;public Field tfUser=new Field(),tfPass=new Field();public object right;public static string serverName;public void actRegisterLeft(){}public void switchToMe(){}
 DOLOGIN
 }
 public class GameCanvas { public static LoginScr loginScr;public static bool isTouch;public static long timeBreakLoading; public static void startWaitDlg(){Events.waits++;}public static void startWaitDlg(string s){Events.waits++;}public static void startOKDlg(string s){Events.errors++;}
 CONNECT
 }
 public class Writer {public void writeUTF(string s){}public void writeByte(int n){} }
 public class Message {public int command; public Message(int c){command=c;} public Writer writer(){return new Writer();}public void cleanup(){} }
 public class Service {static Service me=new Service();public static Service gI(){return me;}public class Target { public void sendMessage(Message m){Events.all.Add(m.command==-101?"guest":"login");} } Target session=new Target();public void setClientType(){Events.all.Add("metadata");}public static Message messageNotLogin(int n){return new Message(-29);}
 LOGIN
 LOGIN2
 }
 public static class Res {public static void outz(string s){} }
 public static class Cout {public static void println(string s){} }
 public class ServerListScreen {public static int ipSelect;public static string[] nameServer={"fixture"};public void perform(int idAction){switch(idAction){CASES}} }
 public static class Scenario {public static int Run(){var screen=new ServerListScreen();GameCanvas.loginScr=new LoginScr();
  Rms.data["acc"]="fixture-account";Rms.data["pass"]="fixture-password";Events.Reset();GameCanvas.loginScr.doLogin();Events.Check(Session_ME.connecting&&!Session_ME.connected&&Events.errors==0&&Events.waits==1);Events.Check(string.Join(",",Events.all)=="connect,metadata,login");
  Rms.data.Clear();Events.Reset();screen.perform(3);Events.Check(Session_ME.connecting&&Events.errors==0&&Events.waits==1);Events.Check(string.Join(",",Events.all)=="connect,metadata,guest");
  Events.Reset();screen.perform(10100);Events.Check(Session_ME.connecting&&Events.errors==0&&Events.waits==1);Events.Check(string.Join(",",Events.all)=="connect,metadata,guest");
  Events.Reset();screen.perform(11);Events.Check(Session_ME.connecting&&Events.errors==0&&Events.waits==1);Events.Check(string.Join(",",Events.all)=="connect,metadata,guest");
  Rms.data["acc"]="fixture-account";Rms.data["pass"]="fixture-password";Events.Reset();Session_ME.connected=true;GameCanvas.loginScr.doLogin();Events.Check(Events.errors==0&&Events.waits==1);Events.Check(string.Join(",",Events.all)=="metadata,login");
  return Events.checks;
 } }
}
'''
parts=['using System;']
for tab in ('Game1','Game2'):
    login=(CLIENT/tab/'LoginScr.cs').read_text(encoding='utf-8')
    servers=(CLIENT/tab/'ServerListScreen.cs').read_text(encoding='utf-8')
    canvas=(CLIENT/tab/'GameCanvas.cs').read_text(encoding='utf-8')
    service=(CLIENT/tab/'Service.cs').read_text(encoding='utf-8')
    perform=method(servers,'public void perform(')
    cases=perform[perform.index('case 3:'):perform.index('case 5:')]
    cases+=perform[perform.index('case 11:'):perform.index('case 12:')]
    cases+=perform[perform.index('case 10100:'):perform.index('\n\t\t\t}',perform.index('case 10100:'))]
    source=template.replace('TAB',tab).replace('DOLOGIN',method(login,'public void doLogin()')).replace('CONNECT',method(canvas,'public static void connect()'))
    source=source.replace('LOGIN2',method(service,'public void login2(string user)')).replace('LOGIN',method(service,'public void login(string username, string pass, string version, sbyte type)')).replace('CASES',cases)
    parts.append(source)
parts.append('class Test { static void Main(){Console.WriteLine("CLIENT_LOGIN_FLOW_CHECKS="+(Game1.Scenario.Run()+Game2.Scenario.Run()));} }')
(OUT/'Flow.cs').write_text('\n'.join(parts),encoding='utf-8')
unity='C:/Program Files/Unity/Hub/Editor/2022.3.62f2/Editor/Data'
framework='C:/Windows/Microsoft.NET/Framework64/v4.0.30319'
exe=OUT/'Flow.exe'
subprocess.run([unity+'/NetCoreRuntime/dotnet.exe',unity+'/DotNetSdkRoslyn/csc.dll','/nologo','/nostdlib+','/target:exe','/out:'+str(exe),'/reference:'+framework+'/mscorlib.dll','/reference:'+framework+'/System.dll',str(OUT/'Flow.cs')],check=True)
subprocess.run([str(exe)],check=True,timeout=15)
