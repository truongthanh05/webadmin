// Render the real panel with disposable, in-memory API responses. No live admin session.
import {execFileSync} from 'node:child_process';
import {mkdtempSync,writeFileSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join,resolve} from 'node:path';
import {pathToFileURL} from 'node:url';
const root=resolve(import.meta.dirname,'..');
const html=execFileSync('php',['-r',`require 'AdminWorkbench.php';require 'Panel.php';$loggedIn=true;$_SESSION=['csrf'=>'qa','admin_user'=>1];require 'public/page.php';`],{cwd:root,encoding:'utf8'});
const dir=mkdtempSync(join(tmpdir(),'nro-records-'));
const test=String.raw`<script>
window.confirm=()=>true;
let saved, dragonSave, luckySave; const resets=[];
const wheel={wheel:0,revision:1,config:{enabled:true,pity:10,shopEnabled:false,ticketCurrency:3,ticketPrice:100,shop:[],vip:[],exchange:[{item:381,ticket:820,quantity:2}]}};
const dragon={revision:1,config:{enabled:true,prices:Array(18).fill(50000),resetPrice:100,cells:Array.from({length:18},()=>({item:381,weight:1,quantity:3,options:null}))}};
const items=[{id:381,name:'Test'}];
window.fetch=async(path,options)=>{
  const api=path.split('?')[0].slice(5);
  let result={};
  if(api==='options')result={options:[{id:50,name:'SD'}],effects:{}};
  if(api==='item')result={template:{name:'Test',options:[]}};
  if(api==='dragon-wheel'){
    if(options?.body)dragonSave=JSON.parse(options.body);
    result={...(dragonSave||dragon),items};
  }
  if(api==='lucky-round'){
    if(options?.body)luckySave=JSON.parse(options.body);
    result={wheels:[luckySave||wheel,{...wheel,wheel:1}],items};
  }
  if(api==='lucky-round/reset-vip'){
    const input=JSON.parse(options.body); resets.push(input);
    result={count:2,token:input.step,auditId:'test-batch'};
  }
  if(api==='wallets')result={items:[{id:1,username:'alice',balance:0,total_vnd:0,name:'Lua'}]};
  if(api==='wallets/adjust'){saved=JSON.parse(options.body);result={receipt:12};}
  if(api==='trades')result={items:[{id:7,player_1:'Lua',player_2:'Gio',item_player_1:'Gold: 5000, Đá (x1),',item_player_2:'Gold: 0'}]};
  if(api==='operations/security')result={ipPage:1,ipTotal:1,since:500,summary:[],cases:[],ips:[{ip:'1.2.3.4',matched_login:100,last_seen:900}],activity:[{account_id:1,username:'alice',kind:'login',last_seen:100},{account_id:2,username:'bob',kind:'login',last_seen:900}]};
  return new Response(JSON.stringify(result));
};
addEventListener('DOMContentLoaded',async()=>{
  const tick=()=>new Promise(resolve=>setTimeout(resolve,30));
  const $=s=>document.querySelector(s);
  const click=async s=>{$(s).click();await tick();};
  try {
    await tick();
    await click('[data-view=wallets]');
    await click('#wallets-rows button');
    const f=$('#wallet-edit').elements;
    f.balance.value=1000000;f.vnd.value=500000;f.reason.value='Test';
    f.balance.dispatchEvent(new Event('input',{bubbles:true}));
    await click('#wallet-edit button[type=submit]');
    if(saved?.balanceAfter!==1000000||saved?.vndAfter!==500000||$('#wallet-dialog').open)throw Error('wallet');
    await click('[data-view=trades]');
    if(!$('#trades-rows').textContent.includes('Đá'))throw Error('trade');
    await click('[data-view=security]');
    $('#ip-lookup').elements.account.value='alice';
    await click('#ip-lookup button');
    await click('#security-ips button');
    if($('#security-ip-detail').hidden||$('#security-activity .ip-recent')?.textContent.indexOf('bob')<0||document.querySelectorAll('#security-activity .ip-recent').length!==1)throw Error('activity');
    const edit=async(selector,value)=>{
      await click(selector+' button');
      await click('#new-option');
      $('#option-rows select').value='50';
      $('#option-rows input').value=value;
      await click('#save-options');
    };
    await click('[data-view=dragon]');
    if(document.querySelectorAll('#dragon-map button').length!==18)throw Error('map');
    await edit('#dragon-cells tr:first-child .reward-options',12);
    $('#dragon-prices input').value=123;
    await click('#dragon-form button[type=submit]');
    if(dragonSave.config.cells[0].options[0][1]!==12||dragonSave.config.cells[1].options!==null||dragonSave.config.prices[0]!==123)throw Error('dragon');
    await click('[data-view=lucky]');
    await edit('#lucky-base tr:last-child .reward-options',13);
    await edit('#lucky-exchange [data-field=requiredOptions]',14);
    await edit('#lucky-exchange [data-field=options]',15);
    await click('#lucky-form button.primary');
    const config=luckySave.config,exchange=config.exchange[0];
    if(config.baseOptions[0].item!==20||config.baseOptions[0].options[0][1]!==13||exchange.requiredOptions[0][1]!==14||exchange.options[0][1]!==15)throw Error('lucky');
    if(!$('#vip-reset-card').hidden)throw Error('Reset visible on normal wheel');
    $('#lucky-wheel').value='1';
    $('#lucky-wheel').dispatchEvent(new Event('change'));
    if($('#vip-reset-card').hidden)throw Error('Reset missing on VIP');
    await click('#vip-reset-open');
    await click('#vip-reset-cancel');
    await click('#vip-reset-open');
    await click('#vip-reset-next');
    await click('#vip-reset-apply');
    if(resets.length!==3||!$('#vip-reset-apply').disabled)throw Error('Missing phrase guard');
    await click('#vip-reset-cancel');
    await click('#vip-reset-open');
    await click('#vip-reset-next');
    $('#vip-reset-phrase').value='RESET VIP';
    $('#vip-reset-phrase').dispatchEvent(new Event('input'));
    await click('#vip-reset-apply');
    if(resets.map(r=>r.step).join()!=='preview,preview,confirm,preview,confirm,apply' ||
       resets[5].token!=='confirm'||resets[5].phrase!=='RESET VIP'||$('#vip-reset-dialog').open||
       !$('#vip-reset-result').textContent.includes('test-batch'))throw Error('VIP reset failed');
    $('#test-out').textContent='PASS wallet, trade, IP, dragon and lucky wheel views';
  }catch(e){$('#test-out').textContent='FAIL '+e.stack+' '+$('#notice').textContent+' '+$('#wallet-edit [data-error]').textContent;}
});
</script>`;
try {
  const file=join(dir,'index.html');
  writeFileSync(file,html.replaceAll('="/','="'+pathToFileURL(join(root,'public')).href+'/').replace('</head>',test+'</head>').replace('</body>','<pre id="test-out"></pre></body>'));
  const dom=execFileSync(process.env.CHROME_PATH||'C:/Program Files/Google/Chrome/Application/chrome.exe',
    ['--headless=new','--no-first-run','--disable-background-networking','--user-data-dir='+join(dir,'profile'),'--virtual-time-budget=3000','--dump-dom',pathToFileURL(file).href],
    {encoding:'utf8',windowsHide:true,timeout:30000,maxBuffer:8000000,stdio:['ignore','pipe','pipe']});
  const result=dom.match(/<pre id="test-out">([^<]*)<\/pre>/)?.[1];
  if(!result?.startsWith('PASS'))throw Error(result||'Did not complete');
  console.log(result);
}finally{rmSync(dir,{recursive:true,force:true,maxRetries:5});}
