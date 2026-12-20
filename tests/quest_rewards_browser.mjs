// Actual admin DOM and scripts; mock API data only. No game or production database required.
import {readFileSync,writeFileSync,mkdirSync} from 'node:fs';
import {execFileSync,spawnSync} from 'node:child_process';
import {resolve,join} from 'node:path';
import {pathToFileURL} from 'node:url';
const root=resolve(import.meta.dirname,'..');
const qa=resolve(root,'../NRONG_source/outputs/quest-rewards-qa/browser');mkdirSync(qa,{recursive:true});
let html=execFileSync('php',['-r',`require '${join(root,'AdminWorkbench.php').replaceAll('\\','/')}'; require '${join(root,'Panel.php').replaceAll('\\','/')}'; $loggedIn=true; $_SESSION=['csrf'=>'qa','admin_user'=>1]; require '${join(root,'public/page.php').replaceAll('\\','/')}';`],{encoding:'utf8',windowsHide:true});
html=html.replace(/<script src="[^"]+" defer><\/script>/g,'').replace(/<link rel="stylesheet"[^>]*>/g,'');
const rows=[];
for(const [kind,targets] of [['main',Array.from({length:24},(_,i)=>i+1)],['daily',[1,2,3,4,5]],['chest',[3,4,5]],['milestone',[5,10,15,20,24]]]) {
  for(const target of targets)rows.push({kind,target,label:kind+' '+target,revision:0,rewards:[{id:-3,quantity:500,options:null,name:'Hồng Ngọc'}]});
}
html=html.replace('</body>',`<pre id="qa-result">WAIT</pre>
<script>
const report={rows:${JSON.stringify(rows)}};let posts=[],mode='ok';window.confirm=()=>true;
window.fetch=async(url,options)=>{
 let status=200,data={database:'qa',gameRunning:true};
 if(url.startsWith('/api/operations/quest-rewards')){
  if(options?.method==='POST'){
   if(options.headers['X-Panel-CSRF']!=='qa')throw Error('CSRF header missing');
   const body=JSON.parse(options.body);posts.push(body);
   if(mode==='conflict'){status=400;data={error:'Mốc đã được sửa. Tải lại cấu hình.'};}
   else {
    const row=report.rows.find(row=>row.kind===body.kind&&row.target===body.target);
    if(row.revision===body.revision){row.revision++;row.rewards=structuredClone(body.rewards);}
    data={...structuredClone(report),message:'Đã lưu phần thưởng.'};
    if(mode==='lost'){mode='ok';return {ok:true,status:200,text:async()=>''};}
   }
  }else data=structuredClone(report);
 }else if(url.startsWith('/api/catalog'))data={items:[{id:457,name:'Thỏi vàng'}],more:false,page:1};
 return {ok:status===200,status,text:async()=>JSON.stringify(data)};
};
window.addEventListener('error',event=>document.querySelector('#qa-result').textContent='FAIL '+event.message);
async function readDashboard(){} async function readWorkbenchView(){}
</script>
<script>${readFileSync(join(root,'public/panel.js'),'utf8')}</script>
<script>${readFileSync(join(root,'public/quests.js'),'utf8')}</script>
<script>
const pause=()=>new Promise(resolve=>setTimeout(resolve,70));let checks=0;
function check(value,label){if(!value)throw Error(label);checks++;}
function input(node,value){node.value=value;node.dispatchEvent(new Event('input',{bubbles:true}));}
function clickText(scope,text){const button=[...scope.querySelectorAll('button')].find(button=>button.textContent===text);if(!button)throw Error('Missing '+text);button.click();}
window.addEventListener('load',async()=>{try{
 const $=id=>document.getElementById(id);
 document.querySelector('[data-view="quest-rewards"]').click();await pause();
 check(!$('quest-rewards').hidden&&$('quest-list').children.length===37,'New navigation loads all 37 reward rows');
 $('quest-list').querySelector('button').click();check(!$('quest-form').hidden,'Open reward editor');
 const first=$('quest-bundle').firstElementChild;
 input(first._questInputs.quantity,'1000');$('quest-add').click();
 const second=$('quest-bundle').lastElementChild;
 clickText(second,'Tìm vật phẩm');await pause();check($('quest-picker').open,'Item picker opens');
 $('quest-picker-rows').querySelector('button').click();check(second._questInputs.id.value==='457','Catalog choice fills item ID');
 input(second._questInputs.quantity,'100');second._questInputs.mode.value='custom';second._questInputs.mode.dispatchEvent(new Event('change'));
 input(second._questInputs.options,'30:1;50:20');$('quest-save').click();await pause();
 check(posts.length===1&&posts[0].kind==='main'&&posts[0].target===1,'Correct selected reward saved');
 check(posts[0].rewards[0].quantity===1000&&posts[0].rewards[0].id===-3,'Resource quantity saved');
 check(posts[0].rewards[1].id===457&&posts[0].rewards[1].quantity===100&&JSON.stringify(posts[0].rewards[1].options)==='[[30,1],[50,20]]','Item quantity/custom options saved');
 check($('quest-detail').textContent.includes('1'),'Revision refreshed after save');
 $('quest-kind').value='milestone';$('quest-kind').dispatchEvent(new Event('change'));check($('quest-list').children.length===5,'Milestone group filter');
 $('quest-list').querySelector('button').click();let current=$('quest-bundle').firstElementChild;
 check(current._questInputs.mode.disabled&&current._questInputs.options.disabled,'Resource options unavailable');
 input(current._questInputs.quantity,'88');mode='conflict';$('quest-save').click();await pause();
 check($('quest-feedback').textContent.includes('Tải lại')&&current._questInputs.quantity.value==='88','Conflicting save retains draft');
 check(!$('quest-save').disabled,'Save unlocked after rejection');
 mode='lost';$('quest-save').click();await pause();check($('quest-feedback').textContent.includes('Chưa nhận'),'Lost reply shown as unconfirmed');
 const previous=JSON.stringify(posts.at(-1));$('quest-save').click();await pause();
 check(JSON.stringify(posts.at(-1))===previous,'Retry reuses same revision and payload');
 check($('quest-feedback').textContent.includes('Đã lưu'),'Retry confirms committed save');
 $('quest-kind').value='daily';$('quest-kind').dispatchEvent(new Event('change'));check($('quest-list').children.length===5,'Daily group filter');
 $('quest-list').querySelector('button').click();current=$('quest-bundle').firstElementChild;
 input(current._questInputs.id,'457');current._questInputs.mode.value='none';current._questInputs.mode.dispatchEvent(new Event('change'));
 $('quest-save').click();await pause();check(JSON.stringify(posts.at(-1).rewards[0].options)==='[]','No options distinct from defaults');
 current=$('quest-bundle').firstElementChild;clickText(current,'Xóa quà');
 const before=posts.length;$('quest-save').click();await pause();check(posts.length===before&&$('quest-feedback').textContent.includes('ít nhất'),'Empty bundle rejected before sending');
 $('quest-reset').click();await pause();check($('quest-bundle').children.length===1,'Reload selected row restores server state');
 input($('quest-bundle').firstElementChild._questInputs.quantity,'99');$('refresh').click();await pause();
 check($('quest-bundle').firstElementChild._questInputs.quantity.value==='500','Global refresh reloads quest rewards, not bosses');
 $('quest-kind').value='chest';$('quest-kind').dispatchEvent(new Event('change'));check($('quest-list').children.length===3,'Chest group filter');
 $('quest-list').querySelector('button').click();current=$('quest-bundle').firstElementChild;
 input(current._questInputs.id,'457');current._questInputs.mode.value='custom';current._questInputs.mode.dispatchEvent(new Event('change'));
 input(current._questInputs.options,'50:1;50:2');const prior=posts.length;$('quest-save').click();await pause();
 check(posts.length===prior&&$('quest-feedback').textContent.includes('trùng'),'Duplicate options rejected in browser');
 document.querySelector('#qa-result').textContent='PASS '+checks+' quest admin browser checks';
}catch(error){document.querySelector('#qa-result').textContent='FAIL '+error.stack;}});
</script></body>`);
const page=join(qa,'quest-admin.html');writeFileSync(page,html);
const chrome='C:/Program Files/Google/Chrome/Application/chrome.exe';
const result=spawnSync(chrome,['--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check',
 `--user-data-dir=${join(qa,'profile')}`,'--virtual-time-budget=12000','--dump-dom',pathToFileURL(page).href],{encoding:'utf8',windowsHide:true,timeout:45000,maxBuffer:8*1024*1024});
writeFileSync(join(qa,'result.html'),result.stdout||'');
const output=result.stdout?.match(/<pre id="qa-result">([^<]*)<\/pre>/)?.[1];
if(!output?.startsWith('PASS'))throw Error(output||result.stderr||String(result.error));console.log(output);
