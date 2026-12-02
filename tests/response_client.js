'use strict';
const fs = require('fs'), vm = require('vm'), assert = require('assert');
let checks = 0, serial = 0;
const check = (condition, label) => { assert(condition, label); checks++; };
const storage = new Map();
const context = vm.createContext({csrf:'fixture',location:{reload(){}},sessionStorage:{getItem:k=>storage.get(k)||null,setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)},
  newGrantId:()=>`00000000-0000-4000-8000-${String(++serial).padStart(12,'0')}`,setTimeout:fn=>fn()});
const source = fs.readFileSync(__dirname+'/../public/panel.js','utf8');
vm.runInContext(source.slice(source.indexOf('async function api('),source.indexOf('// Keep this user')),context);
const reply = (raw, status=200) => async()=>({status,ok:status>=200&&status<300,text:async()=>raw});
(async()=>{
  context.fetch=reply('');
  try { await context.api('operations/maintenance',{}); assert.fail('empty response accepted'); }
  catch(error) { check(error.uncertain===true && !error.message.includes('Unexpected'),'empty POST response is uncertain with readable text'); }
  context.fetch=reply('{"broken":');
  try { await context.api('player/give',{}); assert.fail('truncated response accepted'); }
  catch(error) { check(error.uncertain===true,'truncated POST response is uncertain'); }
  context.fetch=async()=>{throw new Error('network');};
  try { await context.api('player/give',{}); assert.fail('network error accepted'); }
  catch(error) { check(error.uncertain===true,'network loss after mutation does not prove failure'); }
  try { await context.api('player/grant'); assert.fail('GET network error accepted'); }
  catch(error) { check(error.uncertain===false,'read failure never implies a new mutation'); }
  context.fetch=reply('{"error":"denied","uncertain":false}',403);
  try { await context.api('operations/notice',{}); assert.fail('403 accepted'); }
  catch(error) { check(error.status===403 && !error.uncertain,'definite rejection stays a definite rejection'); }
  const one=context.mutationAttempt('notice',{message:'abc'}), retry=context.mutationAttempt('notice',{message:'abc'});
  check(one.requestId===retry.requestId,'same pending intent retains UUID across retries');
  check(context.mutationAttempt('notice',{message:'different'}).requestId!==one.requestId,'different intent receives a new UUID');
  context.clearMutation('notice');check(context.mutationAttempt('notice',{message:'abc'}).requestId!==one.requestId,'confirmed intent can be intentionally sent again');
  let reads=0;
  context.fetch=async()=>({status:200,ok:true,text:async()=>JSON.stringify({commandState:++reads===1?'running':'completed',sent:1})});
  const result=await context.awaitReceipt('operations/receipt?requestId=x','commandState',{commandState:'unconfirmed'},null,4);
  check(result.commandState==='completed'&&reads===2,'lost response is recovered through reads only');
  context.fetch=reply('{"deliveryState":"queued"}');
  check((await context.awaitReceipt('player/grant','deliveryState',{deliveryState:'unconfirmed'},null,2,['queued'])).deliveryState==='queued','durable queued item is a confirmed acceptance');
  context.fetch=reply('{"commandState":"unconfirmed"}');
  check((await context.awaitReceipt('operations/receipt','commandState',{commandState:'unconfirmed'},null,2)).commandState==='unconfirmed','missing acknowledgement is never labelled failed');
  let accountPosts=0, accountReads=0, accountRequest;
  context.fetch=async(path,options)=>{
    if(options?.method==='POST') {accountPosts++;accountRequest=JSON.parse(options.body);return {status:200,ok:true,text:async()=>''};}
    accountReads++;return {status:200,ok:true,text:async()=>JSON.stringify({commandState:'completed',kicked:1,message:'ban completed'})};
  };
  check((await context.submitAccountEdit({id:100,active:1,ban:1})).commandState==='completed'&&accountPosts===1&&accountReads===1,'ban response loss recovers receipt without another mutation');
  context.fetch=reply('{"commandState":"unknown","message":"check account"}');
  const password='private-test-password';
  await context.submitAccountEdit({id:100,active:1,ban:0,password});
  check(!Array.from(storage.values()).some(value=>value.includes(password)),'password edit never persists its password to browser session storage');
  let passwordIds=[];
  context.fetch=async(path,options)=>{passwordIds.push(JSON.parse(options.body).requestId);return {status:200,ok:true,text:async()=>'{"commandState":"unknown"}'};};
  await context.submitAccountEdit({id:100,active:1,ban:0,password});
  await context.submitAccountEdit({id:100,active:1,ban:0,password});
  check(passwordIds[0]===passwordIds[1],'unconfirmed password edit retains one UUID in memory');
  const nodes={'maintenance-state':{textContent:'',classList:{toggle(){}}},'maintenance-open':{disabled:false}};
  context.byId=id=>nodes[id];context.opDate=value=>String(value);
  context.operationState={maintenanceOffset:240000,maintenance:{maintenanceUntil:Date.now()-180000,reason:'test'}};
  const operations=fs.readFileSync(__dirname+'/../public/operations.js','utf8');
  vm.runInContext(operations.slice(operations.indexOf('function paintMaintenance()'),operations.indexOf('setInterval(')),context);
  context.paintMaintenance();check(nodes['maintenance-state'].textContent.includes('ĐANG BẢO TRÌ'),'maintenance display uses server clock despite client being four minutes ahead');
  context.operationState.maintenance.maintenanceUntil=Date.now()-240001;context.paintMaintenance();
  check(nodes['maintenance-state'].textContent.includes('SERVER ĐANG MỞ'),'server-clock deadline still expires normally');
  console.log(JSON.stringify({responseClientChecks:checks}));
})().catch(error=>{console.error(error);process.exitCode=1;});
