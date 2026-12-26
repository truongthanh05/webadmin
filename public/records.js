'use strict';

const recordSeq={wallets:0,trades:0};
const recordPage={wallets:1,trades:1};
const walletEdit=byId('wallet-edit');
let selectedWallet;
function moneyChange(a,b) {
  return detail(opCount(b),opCount(a)+' → '+opCount(b)+' ('+(b>a?'+':'')+opCount(b-a)+')');
}
function recordCells(view,mode,r) {
  if(view==='trades') {
    const party=i=>detail(r['player_'+i],(r['account_'+i]||'Không rõ tài khoản')+
      (!Number(r['snapshot_'+i])&&r['account_'+i]?' · đối chiếu hiện tại':''));
    const offer=i=>el('div',(r['item_player_'+i]||'—').replace(/^Gold: (\d+)/,(_,v)=>opCount(v)+' vàng')
      .replace(/,\s*$/,'').replace(/,\s*/g,'\n'),'trade-offer');
    return [detail('GD-'+r.id,r.time_tran),party(1),offer(1),party(2),offer(2)];
  }
  if(mode==='audit') return [detail('#'+r.id,r.created_at),detail(r.username,'#'+r.account_id),
    moneyChange(r.balance_before,r.balance_after),moneyChange(r.vnd_before,r.vnd_after),detail('Admin '+r.actor,r.reason)];
  const account=detail(r.username,'#'+r.id+(Number(r.ban)?' · Đã khóa':''));
  return [r.position_no?'#'+r.position_no:'—',account,r.name?detail(r.name,'#'+r.player_id):'Chưa có nhân vật',
    detail(opCount(r.total_vnd)+' đ','Tích lũy mốc: '+opCount(r.total_coin)+' Coin'),opCount(r.balance),
    button('Điều chỉnh',()=>openWallet(r))];
}
async function readWalletTradeRecords(view,page=recordPage[view]) {
  const seq=++recordSeq[view];
  const form=byId(view+'-search'), params=new URLSearchParams(new FormData(form));
  const mode=params.get('mode');
  params.set('page',page);
  const titles=view==='trades'?['Mã / Thời gian','Người A','A → B','Người B','B → A']:
    mode==='audit'?['Biên nhận','Tài khoản','Số dư Coin','Tổng nạp (đ)','Người chỉnh / Lý do']:
    ['Hạng','Tài khoản','Nhân vật','Tổng nạp','Số dư Coin','Thao tác'];
  const head=el('tr');
  titles.forEach(t=>head.append(el('th',t)));
  byId(view+'-head').replaceChildren(head);
  const rows=byId(view+'-rows'),pager=byId(view+'-pages');
  pager.replaceChildren();
  rows.replaceChildren(emptyRow(titles.length,'Đang tải…'));
  let data;
  try { data=await api(view+'?'+params); }
  catch(error) {
    if(seq!==recordSeq[view])return;
    rows.replaceChildren(emptyRow(titles.length,error.message));throw error;
  }
  if(seq!==recordSeq[view])return;
  recordPage[view]=page;
  const list=data.items.map(r=>row(...recordCells(view,mode,r)));
  rows.replaceChildren(...(list.length?list:[emptyRow(titles.length,'Không có kết quả.')]));
  const go=async next=>{await readWalletTradeRecords(view,next);form.scrollIntoView({block:'center'});};
  if(page>1)pager.append(button('← Trước',()=>go(page-1)));
  pager.append(el('span','Trang '+page+' · '+list.length+' kết quả'));
  if(data.more)pager.append(button('Tiếp →',()=>go(page+1)));
}
function openWallet(r) {
  selectedWallet=r;
  walletEdit.reset();
  byId('wallet-title').textContent=r.username+' · #'+r.id+(r.name?' · '+r.name:'');
  message('',false,walletEdit.querySelector('[data-error]'));
  walletValues();
  byId('wallet-dialog').showModal();
}
function walletValues() {
  const f=walletEdit.elements, r=selectedWallet;
  const body={id:r.id,username:r.username,reason:f.reason.value.trim()};
  const lines=[];
  for (const field of ['balance','vnd']) {
    const before=Number(field==='balance'?r.balance:r.total_vnd);
    const amount=f[field].valueAsNumber,mode=f[field+'Mode'].value;
    const after=mode==='set'?amount:before+(mode==='add'?amount:-amount);
    const valid=Number.isSafeInteger(before)&&Number.isSafeInteger(after)&&after>=0&&Number.isSafeInteger(amount)&&amount>=0;
    f[field].setCustomValidity(valid?'':'Cần số nguyên hợp lệ. Kết quả không được âm.');
    lines.push((field==='balance'?'Coin: ':'Tổng nạp (đ): ')+opCount(before)+' → '+(valid?opCount(after):'Không hợp lệ'));
    body[field+'Before']=before;body[field+'After']=after;
  }
  byId('wallet-preview').textContent=lines.join('\n');
  return body;
}
walletEdit.addEventListener('input',walletValues);
bindForm('wallet-edit',async()=>{
  const body=walletValues();
  if(!walletEdit.reportValidity())return;
  if(!body.reason)throw new Error('Hãy ghi lý do điều chỉnh.');
  if(body.balanceBefore===body.balanceAfter&&body.vndBefore===body.vndAfter)throw new Error('Chưa có thay đổi.');
  if(!confirm('Cập nhật ví thật của '+body.username+' (#'+body.id+')?\n'+byId('wallet-preview').textContent+'\n'+body.reason))return;
  const key='wallet-'+body.id;
  const {requestId}=mutationAttempt(key,body);
  const dialog=byId('wallet-dialog');
  const close=dialog.querySelector('[data-close]');
  const inputs=walletEdit.querySelectorAll('input,select');
  const block=e=>e.preventDefault();
  dialog.addEventListener('cancel',block);
  close.disabled=true;
  inputs.forEach(input=>input.disabled=true);
  let result;
  try { result=await api('wallets/adjust',{...body,requestId}); }
  finally {
    dialog.removeEventListener('cancel',block);
    close.disabled=false;
    inputs.forEach(input=>input.disabled=false);
  }
  clearMutation(key);
  dialog.close();
  message('Đã ghi nhận điều chỉnh cho '+body.username+' · Biên nhận #'+result.receipt);
  await readWalletTradeRecords('wallets');
});
for(const view of ['wallets','trades']) {
  bindForm(view+'-search',()=>readWalletTradeRecords(view,1));
  byId(view+'-search').addEventListener('reset',()=>setTimeout(()=>run(()=>refreshRecords(view)),0));
}
function refreshRecords(view) {
  if(view==='wallets') {
    const f=byId('wallets-search').elements;
    f.q.placeholder=f.mode.value==='audit'?'Tài khoản, ID hoặc lý do':'Tài khoản, ID tài khoản hoặc nhân vật';
    byId('wallets-tip').textContent={top:'Để chỉnh ví chưa nạp, chọn “Tất cả tài khoản”.',all:'Bao gồm cả tài khoản chưa từng nạp.',audit:'Chỉ hiển thị các điều chỉnh thủ công đã lưu thành công.'}[f.mode.value];
  }
  return readWalletTradeRecords(view,1);
}
byId('wallets-search').elements.mode.addEventListener('change',()=>run(()=>refreshRecords('wallets')));
