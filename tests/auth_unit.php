<?php
declare(strict_types=1);
require dirname(__DIR__) . '/AdminAuth.php';
require dirname(__DIR__) . '/AdminRequest.php';
$folder = dirname(__DIR__) . '/.runtime/auth-unit-' . bin2hex(random_bytes(6));
mkdir($folder, 0700, true);
putenv('NRO_ADMIN_KEY_DIR=' . $folder); putenv('NRO_ADMIN_RUNTIME=' . $folder);
file_put_contents($folder . '/.panel-key-1', str_repeat('a',48));
file_put_contents($folder . '/.panel-key-2', str_repeat('b',48));
$checks = [];
function expect(bool $value, string $label): void { global $checks; if (!$value) throw new RuntimeException($label); $checks[] = $label; }
function invalid(callable $action, string $label): void {
    try { $action(); } catch (InvalidArgumentException) { expect(true,$label); return; }
    throw new RuntimeException('Expected rejection: ' . $label);
}
$one=AdminAuth::identity(str_repeat('a',48));$two=AdminAuth::identity(str_repeat('b',48));
expect($one['user']===1 && $two['user']===2,'each key identifies a different administrator');
expect(AdminAuth::identity('bad')===null && AdminAuth::identity([])===null,'wrong key and non-string rejected');
expect(AdminAuth::claim($one,'browser-A'),'first user claims session');
expect(!AdminAuth::claim($one,'browser-B'),'same key rejected in another browser');
expect(AdminAuth::claim($two,'browser-B'),'second key can run concurrently');
$s1=['admin_user'=>1,'lease_owner'=>'browser-A','key_fingerprint'=>$one['fingerprint'],'expires'=>time()+100];
$s2=['admin_user'=>2,'lease_owner'=>'browser-B','key_fingerprint'=>$two['fingerprint'],'expires'=>time()+100];
expect(AdminAuth::validate($s1) && AdminAuth::validate($s2),'both independent sessions validate');
AdminAuth::release(['admin_user'=>1,'lease_owner'=>'wrong-browser']);
expect(AdminAuth::validate($s1),'foreign session cannot release owner');
AdminAuth::release($s1);
expect(!AdminAuth::validate($s1) && AdminAuth::validate($s2),'logout releases one key only');
expect(AdminAuth::claim($one,'browser-C'),'key can be reused after logout');
$leases=json_decode(file_get_contents($folder.'/key-leases.json'),true);$leases['1']['expires']=time()-1;
file_put_contents($folder.'/key-leases.json',json_encode($leases));
expect(AdminAuth::claim($one,'browser-D'),'expired lease permits a new browser');
$s1['lease_owner']='browser-C';expect(!AdminAuth::validate($s1),'previous owner remains invalid after takeover');
file_put_contents($folder.'/.panel-key-1',str_repeat('c',48));
expect(AdminAuth::validate($s2),'rotating user one key does not log out user two');
$s2['expires']=time()-1;expect(!AdminAuth::validate($s2),'absolute session expiration enforced');
$server=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:18790'];
expect(AdminRequest::context($server,'18790','')['origin']==='http://127.0.0.1:18790','local origin works');
$public='https://test-admin.ngrok-free.app';
expect(AdminRequest::context(['HTTP_HOST'=>'test-admin.ngrok-free.app']+$server,'18790',$public)['secure'],'preserved public host uses secure cookies');
$rewrite=$server+['HTTP_X_FORWARDED_HOST'=>'test-admin.ngrok-free.app','HTTP_X_FORWARDED_PROTO'=>'http, https'];
expect(AdminRequest::context($rewrite,'18790',$public)['origin']===$public,'rewritten host and last ngrok proto value supported');
invalid(fn()=>AdminRequest::context(['HTTP_HOST'=>'evil.test']+$server,'18790',$public),'unconfigured host rejected');
invalid(fn()=>AdminRequest::context(['REMOTE_ADDR'=>'192.0.2.20']+$server,'18790',$public),'direct remote connection rejected');
invalid(fn()=>AdminRequest::context($rewrite,'18790',''),'forwarded host rejected without tunnel configuration');
invalid(fn()=>AdminRequest::requireOrigin(['HTTP_ORIGIN'=>'https://evil.test'],$public),'foreign origin rejected');
invalid(fn()=>AdminRequest::publicOrigin('https://test-admin.ngrok-free.app/path'),'public URL paths rejected');
invalid(fn()=>AdminRequest::publicOrigin('http://test-admin.ngrok-free.app'),'public HTTP origin rejected');
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),PHP_EOL;
foreach (glob($folder.'/*') as $file) unlink($file);
foreach (glob($folder.'/.*') as $file) if (is_file($file)) unlink($file);
rmdir($folder);
