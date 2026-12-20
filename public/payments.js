(() => {
  const root=document.querySelector('#payments');if(!root)return;
  const $=s=>root.querySelector(s),all=s=>[...root.querySelectorAll(s)];
  const node=(tag,text)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;return n;};
  const number=n=>Number(n||0).toLocaleString('vi-VN');
  const names={pending_payment:'Chờ thanh toán',pending_delivery:'Đang cấp quà',completed:'Hoàn tất',expired:'Hết hạn',cancelled:'Đã hủy',failed:'Cần kiểm tra',pending:'Chờ cấp',retry:'Chờ thử lại',delivered:'Đã cấp',processing:'Đang xử lý',AVAILABLE:'Sẵn sàng',RESERVED:'Đang có đơn',COOLDOWN:'Đang nghỉ',REVIEW:'Cần kiểm tra',manual_pending:'Cần đối soát',matched:'Đã khớp',verified:'Đã xác minh',credit:'Tiền vào',debit:'Tiền ra',deposit:'Nạp tiền',exchange:'Đổi Coin'};
  let data,config,revision,dirty=false,page=1,active='overview',reportSequence=0;
  const feedback=(t,error=false)=>{const box=$('#pay-feedback');box.textContent=t;box.hidden=!t;box.dataset.error=String(error);};
  const markDirty=()=>{dirty=true;$('#pay-dirty').textContent='Có thay đổi chưa lưu';};
  const today=()=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Asia/Ho_Chi_Minh',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
  const filter=()=>{const q=new URLSearchParams(new FormData($('#pay-filter')));for(const [k,v] of [...q])if(!v)q.delete(k);q.set('page',page);return '?'+q;};
  async function api(action,body){const r=await fetch('/api/payments/'+action+(!body&&action==='report'?filter():''),{method:body?'POST':'GET',headers:{Accept:'application/json',...(body?{'Content-Type':'application/json','X-Panel-CSRF':document.querySelector('meta[name="panel-csrf"]').content}:{})},...(body?{body:JSON.stringify(body)}:{})});const v=await r.json();if(!r.ok)throw Error(v.error||v.message||'Thao tác chưa thành công.');return v;}
  async function run(work){try{await work();}catch(e){feedback(e.message,true);}}
  const button=(label,action)=>{const b=node('button',label);b.type='button';b.addEventListener('click',()=>run(async()=>{b.disabled=true;try{await action();}finally{b.disabled=false;}}));return b;};
  const badge=value=>{const n=node('span',names[value]||value||'—');n.className='pay-status';n.dataset.status=value;return n;};
  const table=(selector,rows,columns)=>{const body=$(selector);body.replaceChildren();for(const r of rows){const tr=node('tr');for(const c of columns){const td=node('td'),v=c(r);if(v instanceof Node)td.append(v);else td.textContent=v??'—';tr.append(td);}body.append(tr);}if(!rows.length){const tr=node('tr'),td=node('td','Không có dữ liệu phù hợp.');td.colSpan=columns.length;td.className='pay-empty';tr.append(td);body.append(tr);}};
  function pagination(){const sizes={orders:200,review:200,deliveries:100,vault:100,audit:100},rows={orders:data?.orders,review:data?.transactions,deliveries:data?.deliveries,vault:data?.allocations,audit:data?.audit};$('#pay-pagination').hidden=!sizes[active];$('#pay-page').textContent='Trang '+page;$('#pay-prev').disabled=page<=1;$('#pay-next').disabled=!rows[active]||rows[active].length<sizes[active];}
  function tab(key){active=key;$('.pay-filter-card').hidden=!['overview','orders','review'].includes(key);all('[data-pay-tab]').forEach(b=>{const yes=b.dataset.payTab===key;b.setAttribute('aria-selected',String(yes));b.tabIndex=yes?0:-1;});all('[data-pay-pane]').forEach(p=>p.hidden=p.dataset.payPane!==key);pagination();}
  const tabButtons=all('[data-pay-tab]');$('.pay-tabs').setAttribute('role','tablist');
  tabButtons.forEach((b,i)=>{b.id='admin-pay-tab-'+b.dataset.payTab;b.setAttribute('role','tab');b.setAttribute('aria-controls','admin-pay-pane-'+b.dataset.payTab);b.addEventListener('click',()=>{tab(b.dataset.payTab);if(page!==1){page=1;run(load);}});b.addEventListener('keydown',e=>{let next;if(e.key==='ArrowRight')next=(i+1)%tabButtons.length;else if(e.key==='ArrowLeft')next=(i+tabButtons.length-1)%tabButtons.length;else if(e.key==='Home')next=0;else if(e.key==='End')next=tabButtons.length-1;else return;e.preventDefault();tabButtons[next].click();tabButtons[next].focus();});});
  all('[data-pay-pane]').forEach(p=>{p.id='admin-pay-pane-'+p.dataset.payPane;p.setAttribute('role','tabpanel');p.setAttribute('aria-labelledby','admin-pay-tab-'+p.dataset.payPane);});tab('overview');
  const input=(label,value,type='text')=>{const l=node('label',label),i=node('input');i.type=type;i.value=value;l.append(i);return[l,i];};
  function settings(){
    const opened=new Set(all('#pay-tiers details[open]').map(n=>n.dataset.key));
    const general=$('#pay-general');general.replaceChildren();
    for(const [key,label] of Object.entries({accept_orders:'Nhận đơn nạp mới',exchange_enabled:'Mở đổi Coin'})){const[l,i]=input(label,'','checkbox');l.className='check';i.checked=config[key]!==false;i.addEventListener('change',()=>config[key]=i.checked);general.append(l);}
    for(const[key,label]of Object.entries({coin_per_vnd:'Coin nhận / 1 VNĐ',reservation_seconds:'Giữ QR trong (giây)',cooldown_seconds:'VA nghỉ sau đơn (giây)',min_order_interval:'Giãn tạo đơn (giây)'})){const[l,i]=input(label,config[key],'number');i.min=1;i.addEventListener('input',()=>config[key]=Number(i.value));general.append(l);}
    const[l,p]=input('Mệnh giá nạp (VNĐ, ngăn bằng dấu phẩy)',config.packages.join(','));p.addEventListener('change',()=>config.packages=p.value.split(',').map(Number));general.append(l);
    const area=$('#pay-tiers');area.replaceChildren();
    const descriptions={first:'Chỉ giao dịch thành công đầu tiên, nhận một mốc cao nhất.',normal:'Tổng Coin nạp tích lũy, mỗi mã mốc nhận một lần.',vip:'Ngày 1 dùng thưởng thường. Bỏ một ngày sẽ bắt đầu lại chuỗi.',exchange:'Người chơi dùng Coin trong ví để đổi các gói quà này.'};
    for(const[kind,title]of Object.entries({first:'01 · Quà nạp đầu',normal:'02 · Mốc nạp tích lũy',vip:'03 · VIP hằng ngày',exchange:'04 · Gói đổi Coin',svip:'05 · SVIP · thời hạn & điểm danh'})){
      const section=node('details');section.className='pay-setting-group';section.dataset.key=kind;section.open=opened.has(kind);
      section.append(node('summary',kind==='svip'?title:`${title} · ${config[kind].length} mốc`),node('p',kind==='svip'?'Mua thêm cộng tiếp hạn. Ngày mua tính là ngày đầu, sang ngày lúc 00:00 giờ Việt Nam. Bỏ ngày không nhận bù. Quà mới áp dụng cho lượt điểm danh tiếp theo; giá và số ngày mới chỉ áp dụng lần mua sau.':descriptions[kind]));
      for(const t of (kind==='svip'?[config.svip]:config[kind])){
        const card=node('details');card.className='pay-tier-editor';card.dataset.key=kind==='svip'?'svip:plan':kind+':'+t.id;card.open=opened.has(card.dataset.key);
        card.append(node('summary',kind==='svip'?`SVIP · ${number(t.cost)} Coin / ${t.days} ngày`:`${t.name} — ${number(kind==='exchange'?t.cost:t.coin)} Coin${kind==='vip'?' · ngày '+t.day:''}`));
        const fields=node('div');fields.className='fields';
        if(kind==='svip'){const[l,i]=input('Mở bán / gia hạn SVIP','','checkbox');l.className='check';i.checked=t.enabled;i.addEventListener('change',()=>t.enabled=i.checked);fields.append(l);}
        const specs=kind==='svip'?[['cost','Giá đổi (Coin)','number'],['days','Số ngày cộng mỗi lần mua','number']]:[['id','Mã mốc (giữ ổn định)','text'],['name','Tên người chơi nhìn thấy','text'],[kind==='exchange'?'cost':'coin',kind==='exchange'?'Giá đổi (Coin)':'Coin cần đạt','number'],...(kind==='vip'?[['day','Áp dụng từ ngày VIP','number']]:[])];
        for(const[key,label,type]of specs){const[l,i]=input(label,t[key]??1,type);i.required=true;if(type==='number')i.min=1;if(kind==='svip'&&key==='days')i.max=3650;i.addEventListener('input',()=>t[key]=type==='number'?Number(i.value):i.value);fields.append(l);}card.append(fields);
        if(kind==='svip')card.append(node('p','Quà mỗi ngày: có thể thêm đồng thời Hồng Ngọc (-3), thỏi vàng (457) và vật phẩm/cải trang khác. Tắt bán không khóa điểm danh của người đã mua.'));
        const rewards=node('div');rewards.className='pay-reward-editor';
        for(const r of t.rewards){const row=node('div');row.className='pay-reward-row';
          for(const[key,label]of [['id','ID vật phẩm / tài nguyên'],['quantity','Số lượng']]){const[l,i]=input(label,r[key],'number');i.required=true;if(key==='quantity')i.min=1;i.addEventListener('input',()=>r[key]=Number(i.value));row.append(l);}
          const[l,i]=input('Option riêng · ví dụ 30:1;50:20',r.options===null?'':r.options.map(p=>p.join(':')).join(';'));i.placeholder='Để trống: mặc định của vật phẩm';
          i.addEventListener('change',()=>{r.options=i.value.trim()===''?null:i.value.split(';').map(p=>p.split(':').map(Number));mode.textContent=r.options===null?'Đang dùng option mặc định':'Đang dùng option riêng';});
          const mode=node('small',r.options===null?'Đang dùng option mặc định':r.options.length?'Đang dùng option riêng':'Không có option');l.append(mode);row.append(l);
          const actions=node('div');actions.className='pay-actions';actions.append(button('Không option',async()=>{r.options=[];i.value='';mode.textContent='Không có option';markDirty();}),button('Dùng mặc định',async()=>{r.options=null;i.value='';mode.textContent='Đang dùng option mặc định';markDirty();}),button('Xóa quà',async()=>{t.rewards.splice(t.rewards.indexOf(r),1);markDirty();settings();}));row.append(actions);rewards.append(row);
        }
        card.append(rewards);const actions=node('div');actions.className='pay-actions';actions.append(button('+ Thêm quà',async()=>{t.rewards.push({id:457,quantity:1,options:null});markDirty();settings();}));if(kind!=='svip')actions.append(button('Xóa mốc',async()=>{if(!confirm('Xóa mốc này khỏi cấu hình cho đơn mới?'))return;config[kind].splice(config[kind].indexOf(t),1);markDirty();settings();}));card.append(actions);section.append(card);
      }
      if(kind!=='svip')section.append(button('+ Thêm mốc',async()=>{const t={id:kind+'-'+crypto.randomUUID().slice(0,8),name:'Mốc mới',coin:20000,cost:10000,day:2,rewards:[]};config[kind].push(t);markDirty();settings();const group=all('#pay-tiers details').find(n=>n.dataset.key===kind);group.open=true;const card=all('#pay-tiers details').find(n=>n.dataset.key===kind+':'+t.id);card.open=true;card.scrollIntoView({block:'nearest',behavior:'smooth'});}));area.append(section);
    }
    const help=node('p','ID tài nguyên: -1 Vàng · -2 Ngọc · -3 Hồng ngọc · -4 Coupon. ID từ 0 trở lên là vật phẩm. Option 30:1 = Không thể giao dịch.');help.className='pay-caption';area.append(help);
  }
  function chart(model){
    const map=new Map(model.points.map(p=>[p.period,p])),points=[];
    const cursor=new Date(model.from+'T00:00:00Z'),end=new Date(model.to+'T00:00:00Z');
    if(model.bucket==='month')cursor.setUTCDate(1);if(model.bucket==='year')cursor.setUTCMonth(0,1);
    while(cursor<=end){const period=cursor.toISOString().slice(0,model.bucket==='day'?10:model.bucket==='month'?7:4);points.push(map.get(period)||{period,orders:0,revenue:0});if(model.bucket==='day')cursor.setUTCDate(cursor.getUTCDate()+1);else if(model.bucket==='month')cursor.setUTCMonth(cursor.getUTCMonth()+1);else cursor.setUTCFullYear(cursor.getUTCFullYear()+1);}
    $('#pay-chart-total').textContent=number(points.reduce((s,p)=>s+Number(p.revenue),0))+'đ';$('#pay-chart-period').textContent=`${model.from} → ${model.to} · theo ${model.bucket==='day'?'ngày':model.bucket==='month'?'tháng':'năm'}`;
    table('#pay-chart-table',points,[p=>p.period,p=>number(p.orders),p=>number(p.revenue)+'đ']);
    const ns='http://www.w3.org/2000/svg',svg=(tag,attrs={},text)=>{const e=document.createElementNS(ns,tag);for(const[k,v]of Object.entries(attrs))e.setAttribute(k,v);if(text!==undefined)e.textContent=text;return e;};
    const graph=svg('svg',{viewBox:'0 0 1000 300',role:'img','aria-label':'Doanh thu nạp đã xác nhận trong kỳ. Mở Xem số liệu biểu đồ để đọc chi tiết.'});
    const max=Math.max(1,...points.map(p=>Number(p.revenue))),left=90,width=880,height=210,base=248;
    for(let i=0;i<=4;i++){const y=base-height*i/4;graph.append(svg('line',{x1:left,y1:y,x2:970,y2:y,class:'pay-gridline'}),svg('text',{x:left-12,y:y+4,'text-anchor':'end',class:'pay-axis'},new Intl.NumberFormat('vi-VN',{notation:'compact',maximumFractionDigits:1}).format(max*i/4)));}
    const step=width/Math.max(1,points.length),bar=Math.max(2,Math.min(40,step*.65));
    points.forEach((p,i)=>{const h=Number(p.revenue)/max*height,x=left+step*(i+.5);const rect=svg('rect',{x:x-bar/2,y:base-h,width:bar,height:h,rx:Math.min(4,bar/3),class:'pay-bar',tabindex:'0','aria-label':`${p.period}: ${number(p.revenue)} đồng, ${number(p.orders)} đơn`});rect.append(svg('title',{},`${p.period}\n${number(p.revenue)}đ · ${number(p.orders)} đơn`));graph.append(rect);if(i===0||i===points.length-1||i%Math.ceil(points.length/6)===0)graph.append(svg('text',{x,y:275,'text-anchor':'middle',class:'pay-axis'},model.bucket==='day'?p.period.slice(8)+'/'+p.period.slice(5,7):p.period));});
    const container=$('#pay-chart');container.replaceChildren(graph);if(!model.points.length){const empty=node('p','Chưa có doanh thu nạp được xác nhận trong kỳ này.');empty.className='pay-chart-empty';container.append(empty);}
  }
  function vault(){const q=$('#pay-va-search').value.trim().toLocaleLowerCase('vi');const rows=data.vas.filter(v=>[v.va,v.username,v.order_id].join(' ').toLocaleLowerCase('vi').includes(q));table('#pay-vas',rows,[r=>r.va,r=>badge(Number(r.bank_active)===1?'verified':'failed'),r=>{const n=node('div');n.append(badge(r.state));if(Number(r.admin_enabled)!==1)n.append(node('small','Admin ngừng cấp mới'));return n;},r=>(r.username||'—')+' / '+(r.order_id||'—'),r=>(r.reserved_until||'—')+' / '+(r.cooldown_until||'—'),r=>button(Number(r.admin_enabled)===1?'Ngừng cấp mới':'Cho cấp mới',async()=>{await api('va',{id:r.id,enabled:Number(r.admin_enabled)!==1});await load();})]);}
  function summary(){
    const metrics=[['Doanh thu xác nhận',number(data.confirmed_revenue)+'đ','Theo ngày cộng Coin','gold'],['Đơn nạp đã tạo',number(data.summary.deposits),'Theo ngày tạo đơn','blue'],['Chờ thanh toán',number(data.summary.waiting),'Đơn nạp chưa có tiền','amber'],['Cần đối soát',number(data.bank_summary.review),'Giao dịch ngân hàng trong kỳ','rose']];
    const area=$('#pay-summary');area.replaceChildren();for(const[label,value,note,color]of metrics){const n=node('article');n.className='pay-metric '+color;n.append(node('span',label),node('strong',value),node('small',note));area.append(n);}
    $('#pay-review-count').textContent=number(data.bank_summary.review);
    const attention=$('#pay-attention');attention.replaceChildren();for(const[label,count,key]of [['Giao dịch cần đối soát',data.bank_summary.review,'review'],['Đơn nạp đang cấp quà',data.summary.delivering,'deliveries'],['Đơn nạp hết hạn',data.summary.expired,'orders']]){const b=button(label+'  →  '+number(count),async()=>{tab(key);});b.className='pay-attention-row';attention.append(b);}
    attention.append(node('p','Tiền vào ngân hàng trong kỳ: '+number(data.bank_summary.money_in)+'đ. Có thể gồm các khoản chưa khớp đơn.'));
    const va=$('#pay-va-summary');va.replaceChildren();for(const v of data.va_counts){const off=Number(v.bank_active)!==1||Number(v.admin_enabled)!==1;va.append(node('span',`${off?'Ngừng cấp':names[v.state]||v.state}: ${number(v.total)}`));}
    const sync=$('#pay-sync');sync.replaceChildren();for(const s of data.sync){const n=node('div');n.className='pay-sync-row';n.append(node('strong',s.name==='va'?'Kho VA':s.name==='transactions'?'Giao dịch ngân hàng':s.name),node('small',s.last_success?'Đồng bộ lần cuối: '+s.last_success:'Chưa đồng bộ thành công'));if(s.last_error)n.append(node('p',s.last_error));sync.append(n);}if(!data.sync.length)sync.append(node('p','Chưa có dữ liệu đồng bộ.'));
  }
  async function load(){
    const sequence=++reportSequence;$('#pay-refresh').disabled=true;
    try{const result=await api('report');if(sequence!==reportSequence)return;data=result;if(!dirty){config=structuredClone(data.settings);revision=data.revision;settings();}summary();chart(data.revenue_chart);pagination();vault();
      table('#pay-orders',data.orders,[r=>r.id+' / '+r.order_code,r=>r.username,r=>(names[r.kind]||r.kind)+' · '+number(r.total_vnd)+(r.kind==='deposit'?'đ':' Coin'),r=>r.va,r=>badge(r.status),r=>r.created_at]);
      table('#pay-transactions',data.transactions,[r=>r.id+' / '+(r.bank_reference||'—'),r=>r.va,r=>(names[r.direction]||r.direction)+' · '+number(r.amount_vnd)+'đ',r=>r.transaction_at,r=>{const n=node('div');n.append(badge(r.verification_status));if(r.review_reason)n.append(node('small',r.review_reason));return n;},r=>r.order_id?node('span','Đơn #'+r.order_id):button('Chọn đối soát',async()=>{$('#pay-match-panel').open=true;$('#pay-match [name=transaction]').value=r.id;$('#pay-match [name=order]').focus();$('#pay-match-panel').scrollIntoView({behavior:'smooth'});})]);
      table('#pay-deliveries',data.deliveries,[r=>r.id+' / '+(r.name||r.game_account_id),r=>r.delivery_key,r=>{const n=node('div');n.append(badge(r.status),node('small',number(r.attempt_count)+' lần thử'));return n;},r=>r.last_error_code,r=>['pending','retry','failed'].includes(r.status)?button('Thử cấp lại',async()=>{const reason=prompt('Lý do thử cấp lại (ít nhất 10 ký tự):');if(!reason)return;const response=await api('retry',{id:r.id,reason});feedback(response.message);await load();}):'—']);
      table('#pay-allocations',data.allocations,[r=>r.va,r=>r.order_id+' / '+r.account_id,r=>number(r.amount)+'đ',r=>r.allocated_at+' / '+r.expires_at+' / '+(r.released_at||'—'),r=>r.reason]);table('#pay-audit',data.audit,[r=>r.created_at,r=>r.action,r=>r.details_json]);
    }finally{if(sequence===reportSequence)$('#pay-refresh').disabled=false;}
  }
  function range(value){const end=today(),start=new Date(end+'T00:00:00Z');if(value==='all')start.setUTCFullYear(2000,0,1);else if(value==='month')start.setUTCDate(1);else if(value!=='today')start.setUTCDate(start.getUTCDate()-Number(value)+1);$('#pay-filter [name=from]').value=start.toISOString().slice(0,10);$('#pay-filter [name=to]').value=end;all('[data-pay-range]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.payRange===value)));}
  range('30');
  all('[data-pay-range]').forEach(b=>b.addEventListener('click',()=>{range(b.dataset.payRange);page=1;run(load);}));
  $('#pay-filter').addEventListener('submit',e=>{e.preventDefault();if($('#pay-filter [name=from]').value>$('#pay-filter [name=to]').value){feedback('Ngày bắt đầu phải trước hoặc bằng ngày kết thúc.',true);return;}all('[data-pay-range]').forEach(b=>b.setAttribute('aria-pressed','false'));page=1;run(load);});
  $('#pay-filter').addEventListener('reset',()=>setTimeout(()=>{range('30');page=1;run(load);},0));
  $('#pay-refresh').addEventListener('click',()=>run(load));document.querySelector('[data-view="payments"]').addEventListener('click',()=>run(load));
  $('#pay-prev').addEventListener('click',()=>run(async()=>{page=Math.max(1,page-1);await load();}));$('#pay-next').addEventListener('click',()=>run(async()=>{page++;await load();}));$('#pay-va-search').addEventListener('input',()=>data&&vault());
  $('#pay-discard').addEventListener('click',()=>{if(dirty&&!confirm('Bỏ các thay đổi chưa lưu và tải cấu hình mới nhất?'))return;dirty=false;$('#pay-dirty').textContent='Chưa có thay đổi.';run(load);});
  $('#pay-settings').addEventListener('input',markDirty);$('#pay-settings').addEventListener('change',markDirty);
  $('#pay-settings').addEventListener('invalid',e=>{let p=e.target.parentElement;while(p&&p!==root){if(p.tagName==='DETAILS')p.open=true;p=p.parentElement;}},true);
  $('#pay-settings').addEventListener('submit',e=>{e.preventDefault();run(async()=>{const save=$('#pay-save');save.disabled=true;try{await api('settings',{revision,settings:config});dirty=false;$('#pay-dirty').textContent='Đã lưu cấu hình.';feedback('Đã lưu. Giá/thời hạn áp dụng cho đơn mới; quà SVIP áp dụng cho lượt điểm danh tiếp theo.');await load();}finally{save.disabled=false;}});});
  $('#pay-match').addEventListener('submit',e=>{e.preventDefault();const v=Object.fromEntries(new FormData(e.target));if(!confirm(`Ghép giao dịch ${v.transaction} vào đơn ${v.order}? Chỉ tiếp tục khi đã xác minh đúng người chuyển.`))return;run(async()=>{const r=await api('match',v);feedback(r.message);await load();});});
  all('[data-pay-action]').forEach(b=>b.addEventListener('click',()=>run(async()=>{b.disabled=true;try{const r=await api(b.dataset.payAction,{});feedback(r.message);await load();}finally{b.disabled=false;}})));
  window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue='';}});
})();
