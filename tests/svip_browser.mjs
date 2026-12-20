// UI only: actual admin DOM/JS, private DB report, mocked settings POST (no live panel).
import {readFileSync,writeFileSync,mkdirSync} from 'node:fs';
import {execFileSync,spawnSync} from 'node:child_process';
import {resolve,join} from 'node:path';
import {pathToFileURL} from 'node:url';
const root=resolve(import.meta.dirname,'..'), qa=resolve(root,'../NRONG_source/outputs/svip-qa/browser');
mkdirSync(qa,{recursive:true});
const report=JSON.parse(execFileSync('php',['-r',`
require '${resolve(root,'../nrovipxyz-web/payments/bootstrap.php').replaceAll('\\','/')}';
$db=new PDO('mysql:host=127.0.0.1;port=23317;dbname=nro_payments_qa;charset=utf8mb4','root','');
if(!str_contains(str_replace('\\\\','/',strtolower($db->query('SELECT @@datadir')->fetchColumn())),'/outputs/svip-qa/mysql/'))throw new RuntimeException('Private fixture required');
$s=new NroPayments\\PaymentService($db,['enabled'=>true]);echo json_encode($s->report(),JSON_THROW_ON_ERROR);
`],{encoding:'utf8',windowsHide:true}));
const escaped=JSON.stringify(report).replaceAll('<','\\u003c');
const html=`<!doctype html><meta charset="utf-8"><meta name="panel-csrf" content="qa"><button data-view="payments">Payments</button>
${readFileSync(join(root,'public/payments.php'),'utf8').replace('class="view" hidden','class="view"')}
<pre id="qa-result">WAIT</pre><script>
const report=${escaped};let saved;
window.fetch=async(url,options)=>({ok:true,json:async()=>{if(options?.method==='POST'){saved=JSON.parse(options.body);report.settings=saved.settings;report.revision++;return {};}return structuredClone(report);}});
window.addEventListener('error',e=>document.querySelector('#qa-result').textContent='FAIL '+e.message);
</script><script>${readFileSync(join(root,'public/payments.js'),'utf8')}</script><script>
const pause=()=>new Promise(r=>setTimeout(r,100));
(async()=>{try{
 document.querySelector('[data-view="payments"]').click();await pause();
 document.querySelector('[data-pay-tab="settings"]').click();
 const group=document.querySelector('[data-key="svip"]');if(!group)throw Error('SVIP group missing');group.open=true;
 const card=group.querySelector('.pay-tier-editor');card.open=true;
 const before=JSON.stringify(report.settings.exchange);
 const numeric=card.querySelectorAll('.fields input[type=number]');
 for(const [input,value] of [[numeric[0],125000],[numeric[1],45]]){input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));}
 const add=[...card.querySelectorAll('button')].find(b=>b.textContent==='+ Thêm quà');add.click();await pause();
 const rows=document.querySelector('[data-key="svip"]').querySelectorAll('.pay-reward-row');
 const last=rows[rows.length-1],nums=last.querySelectorAll('input[type=number]');
 for(const [input,value] of [[nums[0],457],[nums[1],100]]){input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));}
 const options=last.querySelector('input[type=text]');options.value='30:1';options.dispatchEvent(new Event('change',{bubbles:true}));
 document.querySelector('#pay-save').click();await pause();
 if(!saved)throw Error('Settings form did not submit: '+document.querySelector('#pay-feedback').textContent);
 if(saved.settings.svip.cost!==125000||saved.settings.svip.days!==45)throw Error('Price/days not saved');
 const reward=saved.settings.svip.rewards.at(-1);
 if(reward.id!==457||reward.quantity!==100||JSON.stringify(reward.options)!=='[[30,1]]')throw Error('Mixed reward/options lost');
 if(JSON.stringify(saved.settings.exchange)!==before)throw Error('Existing exchange offers modified');
 document.querySelector('#qa-result').textContent='PASS SVIP admin UI: price, days, add item, custom options, save, existing offers preserved';
}catch(e){document.querySelector('#qa-result').textContent='FAIL '+e.stack;}})();
</script>`;
const page=join(qa,'admin.html');writeFileSync(page,html);
const chrome='C:/Program Files/Google/Chrome/Application/chrome.exe';
const result=spawnSync(chrome,['--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check',`--user-data-dir=${join(qa,'profile')}`,'--virtual-time-budget=5000','--dump-dom',pathToFileURL(page).href],{encoding:'utf8',windowsHide:true,timeout:45000,maxBuffer:8*1024*1024});
writeFileSync(join(qa,'result.html'),result.stdout||'');
const output=result.stdout?.match(/<pre id="qa-result">([^<]*)<\/pre>/)?.[1];
if(!output?.startsWith('PASS'))throw Error(output||result.stderr||String(result.error));
console.log(output);
