(() => {
  const root=document.querySelector('#payments');if(!root)return;
  const $=s=>root.querySelector(s), node=(tag,text)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;return n;};
  let data,filter='',page=1;const feedback=t=>$('#pay-feedback').textContent=t;
  async function api(action,body){const r=await fetch('/api/payments/'+action+(!body&&action==='report'?filter:''),{method:body?'POST':'GET',headers:{Accept:'application/json',...(body?{'Content-Type':'application/json','X-Panel-CSRF':document.querySelector('meta[name="panel-csrf"]').content}:{})},...(body?{body:JSON.stringify(body)}:{})});const v=await r.json();if(!r.ok)throw Error(v.error||v.message||'Thao tác chưa thành công.');return v;}
  async function run(work){try{await work();}catch(e){feedback(e.message);}}
  const table=(selector,rows,columns)=>{const body=$(selector);body.replaceChildren();for(const r of rows){const tr=node('tr');for(const c of columns){const td=node('td');const value=c(r);if(value instanceof Node)td.append(value);else td.textContent=value??'—';tr.append(td);}body.append(tr);}};
  const input=(label,value,type='text')=>{const l=node('label',label),i=node('input');i.type=type;i.value=value;l.append(i);return [l,i];};
  const button=(text,action)=>{const b=node('button',text);b.type='button';b.addEventListener('click',()=>run(action));return b;};
  function settings(){
    const general=$('#pay-general');general.replaceChildren();
    for(const [key,label] of Object.entries({accept_orders:'Nhận đơn nạp mới',exchange_enabled:'Mở đổi Coin'})){
      const [l,i]=input(label,'','checkbox');l.className='check';i.checked=data.settings[key]!==false;i.addEventListener('change',()=>data.settings[key]=i.checked);general.append(l);
    }
    for(const [key,label] of Object.entries({coin_per_vnd:'Coin / 1 VNĐ',reservation_seconds:'Giữ VA (giây)',cooldown_seconds:'Cooldown (giây)',min_order_interval:'Giãn tạo đơn (giây)'})){
      const [l,i]=input(label,data.settings[key],'number');i.min=1;i.addEventListener('input',()=>data.settings[key]=Number(i.value));general.append(l);
    }
    const [l,p]=input('Mệnh giá VNĐ, ngăn dấu phẩy',data.settings.packages.join(','));p.addEventListener('change',()=>data.settings.packages=p.value.split(',').map(Number));general.append(l);
    const area=$('#pay-tiers');area.replaceChildren();
    for(const [kind,title] of Object.entries({first:'Nạp đầu · mốc cao nhất',normal:'Nạp thường · tích lũy',vip:'VIP theo ngày liên tiếp',exchange:'Đổi Coin'})){
      const section=node('details');section.open=true;section.append(node('summary',title));
      for(const t of data.settings[kind]){
        const card=node('div');card.className='card';const fields=node('div');fields.className='fields';
        for(const [key,label,type] of [['id','Mã ổn định','text'],['name','Tên hiển thị','text'],[kind==='exchange'?'cost':'coin',kind==='exchange'?'Giá Coin':'Mốc Coin','number'],...(kind==='vip'?[['day','Từ ngày VIP','number']]:[])]){
          const [l,i]=input(label,t[key]??1,type);i.required=true;i.addEventListener('input',()=>t[key]=type==='number'?Number(i.value):i.value);fields.append(l);
        }card.append(fields);
        const rewards=node('div');
        for(const r of t.rewards){const row=node('div');row.className='fields';
          for(const [key,label] of [['id','ID vật phẩm / -1 Vàng / -2 Ngọc / -3 HN / -4 Coupon'],['quantity','Số lượng']]){const [l,i]=input(label,r[key],'number');i.required=true;i.addEventListener('input',()=>r[key]=Number(i.value));row.append(l);}
          const [l,i]=input('Option ID:Giá trị; để trống = mặc định',r.options===null?'':r.options.map(p=>p.join(':')).join(';'));
          i.addEventListener('change',()=>{r.options=i.value.trim()===''?null:i.value.split(';').map(p=>p.split(':').map(Number));});row.append(l);
          row.append(button('Không option',async()=>{r.options=[];i.value='';}),button('Xóa quà',async()=>{t.rewards.splice(t.rewards.indexOf(r),1);settings();}));rewards.append(row);
        }card.append(rewards,button('+ Thêm quà',async()=>{t.rewards.push({id:457,quantity:1,options:null});settings();}),button('Xóa mốc',async()=>{data.settings[kind].splice(data.settings[kind].indexOf(t),1);settings();}));section.append(card);
      }
      section.append(button('+ Thêm mốc',async()=>{data.settings[kind].push({id:kind+'-'+crypto.randomUUID().slice(0,8),name:'Mốc mới',coin:20000,cost:10000,day:2,rewards:[]});settings();}));area.append(section);
    }
  }
  async function load(){
    const current=new URLSearchParams(filter);current.set('page',String(page));filter='?'+current;
    data=await api('report');settings();$('#pay-page').textContent='Trang '+page;$('#pay-prev').disabled=page<=1;$('#pay-next').disabled=data.orders.length<200&&data.transactions.length<200&&data.deliveries.length<100&&data.allocations.length<100&&data.audit.length<100;
    data.summary.revenue=data.confirmed_revenue;const sum=$('#pay-summary');sum.replaceChildren();for(const [k,v] of Object.entries({...data.summary,...data.bank_summary}))sum.append(node('p',({deposits:'Đơn nạp',revenue:'Doanh thu VNĐ theo ngày xác nhận',waiting:'Chờ thanh toán',expired:'Hết hạn',delivering:'Đang cấp quà',transactions:'Giao dịch ngân hàng',money_in:'Tiền vào ngân hàng',review:'Cần đối soát'}[k]||k)+': '+Number(v||0).toLocaleString('vi-VN')));
    for(const v of data.va_counts)sum.append(node('p',`VA ${Number(v.bank_active)!==1||Number(v.admin_enabled)!==1?'Ngừng cấp':v.state}: ${v.total}`));
    $('#pay-sync').textContent=data.sync.map(s=>`${s.name}: ${s.last_success||'chưa đồng bộ'} · ${s.last_error||'OK'}`).join(' | ');
    table('#pay-vas',data.vas,[r=>r.va,r=>r.bank_active?'Hoạt động':'Ngừng',r=>r.state+(r.admin_enabled?'':' · Admin tạm ngừng'),r=>(r.username||'')+' / '+(r.order_id||''),r=>(r.reserved_until||'')+' / '+(r.cooldown_until||''),r=>button(r.admin_enabled?'Ngừng cấp mới':'Cho cấp mới',async()=>{await api('va',{id:r.id,enabled:Number(r.admin_enabled)!==1});await load();})]);
    table('#pay-orders',data.orders,[r=>r.id+' / '+r.order_code,r=>r.username,r=>r.kind+' / '+r.total_vnd,r=>r.va,r=>r.status,r=>r.created_at]);
    table('#pay-transactions',data.transactions,[r=>r.id+' / '+(r.bank_reference||''),r=>r.va,r=>r.direction+' '+r.amount_vnd,r=>r.transaction_at,r=>r.verification_status+' / '+(r.review_reason||''),r=>button('Chọn đối soát',async()=>{$('#pay-match [name=transaction]').value=r.id;$('#pay-match').scrollIntoView({behavior:'smooth'});})]);
    table('#pay-deliveries',data.deliveries,[r=>r.id+' / '+(r.name||r.game_account_id),r=>r.delivery_key,r=>r.status+' / '+r.attempt_count,r=>r.last_error_code,r=>button('Thử lại cùng lượt',async()=>{const reason=prompt('Lý do thử cấp lại (ít nhất 10 ký tự):');if(!reason)return;await api('retry',{id:r.id,reason});await load();})]);
    table('#pay-allocations',data.allocations,[r=>r.va,r=>r.order_id+' / '+r.account_id,r=>r.amount,r=>r.allocated_at+' / '+r.expires_at+' / '+(r.released_at||''),r=>r.reason]);
    table('#pay-audit',data.audit,[r=>r.created_at,r=>r.action,r=>r.details_json]);
  }
  $('#pay-refresh').addEventListener('click',()=>run(load));
  document.querySelector('[data-view="payments"]').addEventListener('click',()=>run(load));
  $('#pay-filter').addEventListener('submit',e=>{e.preventDefault();const v=new URLSearchParams(new FormData(e.target));for(const [k,x] of [...v])if(!x)v.delete(k);filter='?'+v;page=1;run(load);});
  $('#pay-prev').addEventListener('click',()=>run(async()=>{page=Math.max(1,page-1);await load();}));
  $('#pay-next').addEventListener('click',()=>run(async()=>{page++;await load();}));
  $('#pay-settings').addEventListener('submit',e=>{e.preventDefault();run(async()=>{await api('settings',{revision:data.revision,settings:data.settings});feedback('Đã lưu cấu hình.');await load();});});
  $('#pay-match').addEventListener('submit',e=>{e.preventDefault();const v=Object.fromEntries(new FormData(e.target));if(!confirm(`Xác nhận ghép giao dịch ${v.transaction} vào đơn ${v.order}? Chỉ tiếp tục sau khi xác minh đúng người chuyển.`))return;run(async()=>{const r=await api('match',v);feedback(r.message);await load();});});
  root.querySelectorAll('[data-pay-action]').forEach(b=>b.addEventListener('click',()=>run(async()=>{b.disabled=true;try{const r=await api(b.dataset.payAction,{});feedback(r.message);await load();}finally{b.disabled=false;}})));
})();
