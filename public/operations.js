'use strict';

const operationViews = ['mobs', 'control', 'security', 'giftcodes'];
const operationState = {maps: [], codes: [], mob: null, case: null, code: null, maintenance: null, maintenanceOffset: 0, maintenanceVerifiedAt: 0};
const opDate = value => value ? new Date(Number(value)).toLocaleString('vi-VN') : '—';
const opCount = value => Number(value).toLocaleString('vi-VN');
const opBadge = (text, level = '') => el('span', text, 'ops-badge ' + level);
const opReason = {seven_day_limit:'Vượt tổng tài khoản đăng nhập trong 7 ngày',registration_limit:'Vượt số tài khoản đăng ký trong 7 ngày',mixed_limit:'Vượt tổng đăng nhập và đăng ký trong 7 ngày',online_limit:'Vượt số tài khoản online cùng lúc'};
const giftStates = {active: 'Đang lưu hành', draft: 'Bản nháp', paused: 'Tạm dừng', revoked: 'Thu hồi'};
const giftResources = {'-1': 'Vàng', '-2': 'Ngọc xanh', '-3': 'Hồng ngọc', '-4': 'Coupon'};

async function readOperationsView() {
  if (state.view === 'control') await readControl();
  if (state.view === 'mobs') await readMobs();
  if (state.view === 'security') await readSecurity();
  if (state.view === 'giftcodes') await readGiftcodes();
}

function opSubmit(id, action, output) {
  byId(id).addEventListener('submit', event => {
    event.preventDefault();
    const submit = event.submitter;
    if (submit?.disabled) return;
    if (submit) submit.disabled = true;
    if (output) message('', false, byId(output));
    run(action, output ? byId(output) : undefined).finally(() => { if (submit) submit.disabled = false; });
  });
}

document.querySelectorAll('[data-close]').forEach(node => node.addEventListener('click', () => byId(node.dataset.close).close()));

async function readControl() {
  operationState.maintenanceVerifiedAt = 0;
  paintMaintenance();
  try { operationState.maintenance = await api('operations/control'); }
  catch (error) { paintMaintenance(); throw error; }
  operationState.maintenanceVerifiedAt = Date.now();
  if (Number.isFinite(Number(operationState.maintenance.serverTime))) operationState.maintenanceOffset = Date.now() - Number(operationState.maintenance.serverTime);
  paintMaintenance();
}

function paintMaintenance() {
  const control = operationState.maintenance;
  if (!control) return;
  const left = Math.max(0, Number(control.maintenanceUntil) - (Date.now() - operationState.maintenanceOffset));
  byId('maintenance-state').textContent = control.maintenance && ['saving','failed'].includes(control.saveStatus)
    ? 'ĐANG BẢO TRÌ LƯU DỮ LIỆU · Chưa tự mở đăng nhập khi còn dữ liệu chưa lưu. Không tắt Java.'
    : control.maintenance && !left
    ? 'ĐANG GIỮ BẢO TRÌ · Chưa lưu xong dữ liệu; không tự mở đăng nhập. Không tắt Java.'
    : left > 0
    ? `ĐANG BẢO TRÌ · Còn khoảng ${Math.ceil(left / 60000)} phút · Mở lại lúc ${opDate(control.maintenanceUntil)} · ${control.reason}`
    : 'SERVER ĐANG MỞ · Người chơi có thể đăng nhập. Mặc định: tổng 5 tài khoản, 3 đăng ký trong 7 ngày và 5 online; từng IP có thể có whitelist, blacklist hoặc giới hạn riêng.';
  byId('maintenance-state').classList.toggle('error', !!control.maintenance);
  const fresh = Date.now() - operationState.maintenanceVerifiedAt < 15000;
  const safe = fresh && left > 0 && control.maintenance === true && control.safeToStop === true && control.saveStatus === 'saved';
  const output = byId('maintenance-save-result');
  output.textContent = safe
    ? `ĐÃ LƯU XONG — CÓ THỂ TẮT SERVER BẰNG CTRL+C · Nhân vật: ${opCount(control.saved)}/${opCount(control.total)}. Chỉ tắt khi trạng thái bảo trì này còn hiệu lực.`
    : !fresh ? 'CHƯA XÁC NHẬN — Chưa nhận được trạng thái mới từ Java. Không tắt server.'
    : control.saveStatus === 'saving' ? `ĐANG LƯU ${opCount(control.saved)}/${opCount(control.total)} nhân vật — Đợi xác nhận, chưa tắt server.`
    : control.saveStatus === 'failed' ? `CHƯA AN TOÀN ĐỂ TẮT SERVER · Đã lưu ${opCount(control.saved)}/${opCount(control.total)} nhân vật. Kiểm tra lỗi DB rồi bấm Thực thi bảo trì để thử lưu lại.`
    : 'CHƯA XÁC NHẬN LƯU — Bật bảo trì và chờ xác nhận trước khi tắt server.';
  output.classList.toggle('error', !safe);
  byId('maintenance-save-errors').hidden = !(control.saveErrors || []).length;
  byId('maintenance-save-errors').textContent = (control.saveErrors || []).map(entry =>
    [entry.accountId ? `Tài khoản #${entry.accountId}` : '', entry.name || '', entry.message || 'Lưu thất bại'].filter(Boolean).join(' · ')
  ).join('\n');
  byId('maintenance-open').disabled = !fresh || !left || ['saving','failed'].includes(control.saveStatus);
  byId('maintenance-form').querySelector('button[type="submit"]').disabled = fresh && control.saveStatus === 'saving';
}
let maintenancePollRunning = false;
setInterval(async () => {
  if (state.view !== 'control') return;
  paintMaintenance();
  if (maintenancePollRunning) return;
  maintenancePollRunning = true;
  try { await readControl(); } catch { /* never keep a stale safe-to-stop confirmation */ }
  finally { maintenancePollRunning = false; }
}, 2000);

byId('notice-form').elements.scope.addEventListener('change', () => {
  const single = byId('notice-form').elements.scope.value === 'account';
  byId('notice-account-field').hidden = !single;
  byId('notice-form').elements.accountId.required = single;
});
opSubmit('notice-form', async () => {
  const form = byId('notice-form').elements;
  const result = await submitCommand('notice', {message: form.message.value, accountId: form.scope.value === 'all' ? 0 : Number(form.accountId.value)}, async () => {
    byId('notice-result').textContent = 'Server đang xử lý thông báo. Đang kiểm tra xác nhận gửi…';
  });
  byId('notice-result').textContent = result.commandState && result.commandState !== 'completed' ? result.message
    : Number(result.failed) ? `Đã gửi tới ${result.sent} tài khoản; chưa xác nhận được ${result.failed} kết nối (ID: ${(result.failedAccounts || []).join(', ')}).`
    : Number(result.sent) ? `Đã gửi hộp thông báo tới ${result.sent} tài khoản online.` : 'Không có người nhận đang online. Chưa gửi thông báo.';
});
opSubmit('maintenance-form', async () => {
  const form = byId('maintenance-form').elements;
  if (!confirm(`Đóng đăng nhập trong ${form.minutes.value} phút và đăng xuất toàn bộ người chơi ngay?`)) return;
  // A deliberate retry after a known save failure needs a fresh receipt ID.
  if (operationState.maintenance?.saveStatus === 'failed' && Date.now() - operationState.maintenanceVerifiedAt < 15000) clearMutation('command-maintenance');
  const result = await submitCommand('maintenance', {minutes: Number(form.minutes.value), reason: form.reason.value}, async () => {
    message('Server đang lưu và ngắt các phiên. Chưa được tắt Java.');
    try { await readControl(); } catch { }
  });
  if (!result.commandState || result.commandState === 'completed') {
    // A receipt is historical. Only the fresh control endpoint can authorize Ctrl+C.
    message(result.saveStatus === 'failed'
      ? 'Có dữ liệu chưa lưu được. Không tắt Java; xem lỗi và thực thi bảo trì lại sau khi xử lý.'
      : 'Đã xử lý yêu cầu bảo trì. Đang kiểm tra trạng thái lưu hiện tại…', result.saveStatus === 'failed');
  } else message(result.message || 'Server vẫn đang xử lý bảo trì. Kiểm tra lại bằng cùng mã yêu cầu.');
  try { await readControl(); } catch { }
});
byId('maintenance-open').addEventListener('click', () => run(async () => {
  const button = byId('maintenance-open'); button.disabled = true;
  try {
    const result = await submitCommand('maintenance', {minutes: 0, reason: ''}, async () => message('Đang chờ server xác nhận mở lại đăng nhập…'));
    if (!result.commandState || result.commandState === 'completed') {
      operationState.maintenance = result; paintMaintenance(); message('Đã mở lại đăng nhập game.');
    } else message(result.message || 'Yêu cầu mở lại server đang được xử lý.');
  } finally { try { await readControl(); } catch { button.disabled = false; } }
}));

async function submitCommand(kind, body, pending) {
  const attempt = mutationAttempt('command-' + kind, body);
  let result;
  try { result = await api('operations/' + kind, {...body, requestId: attempt.requestId}); }
  catch (error) {
    if (!error.uncertain) throw error;
    result = {requestId: attempt.requestId, commandState: 'unconfirmed', message: error.message};
  }
  if (result.commandState) result = await awaitReceipt('operations/receipt?requestId=' + attempt.requestId, 'commandState', result, pending);
  if (result.commandState === 'failed') { clearMutation('command-' + kind); throw new Error(result.message); }
  if (!result.commandState || result.commandState === 'completed') clearMutation('command-' + kind);
  return result;
}
opSubmit('quick-ban-form', async () => {
  const form = byId('quick-ban-form').elements;
  const id = Number(form.id.value), ban = Number(form.ban.value);
  const {accounts} = await api('accounts?q=' + id);
  const account = accounts.find(entry => Number(entry.id) === id);
  if (!account) throw new Error('Không tìm thấy ID tài khoản.');
  if (!confirm(`${ban ? 'Khóa và đăng xuất ngay' : 'Mở khóa'} tài khoản ${account.username} (#${id})?`)) return;
  const result = await submitAccountEdit({id, ban, active: Number(account.active), password: ''}, async () => message('Server đang xử lý trạng thái tài khoản. Đang kiểm tra biên nhận…'));
  message(result.message);
});

async function readMobs() {
  const data = await api('operations/mobs');
  operationState.maps = data.maps;
  paintMobMaps();
}
function paintMobMaps() {
  const query = byId('mob-map-search').value.trim().toLocaleLowerCase('vi');
  const current = byId('mob-map-select').value;
  const maps = operationState.maps.filter(map => `${map.id} ${map.name}`.toLocaleLowerCase('vi').includes(query));
  byId('mob-map-select').replaceChildren(...maps.map(map => new Option(`#${map.id} · ${map.name}`, map.id)));
  if (maps.some(map => String(map.id) === current)) byId('mob-map-select').value = current;
  paintMobs();
}
function paintMobs() {
  const map = operationState.maps.find(map => String(map.id) === byId('mob-map-select').value);
  byId('mob-map-note').textContent = map ? `${map.zones} khu · ${map.mobs.length} ô quái. Chọn Chỉnh để thay đổi chỉ số của cùng ô ở mọi khu.` : 'Không tìm thấy map có quái.';
  byId('mob-rows').replaceChildren(...(map ? map.mobs.map(mob => row(
    detail(mob.name, `Ô ${mob.slot} · Template #${mob.templateId}${mob.custom ? ' · Đã tùy chỉnh' : ''}`), opCount(mob.hp),
    Number(mob.damage) ? opCount(mob.damage) : `${mob.percentDamage}% HP`, mob.level, `${mob.percentPotential}% HP`,
    button('Chỉnh', () => editMob(map, mob)))) : [emptyRow(6, 'Chưa có quái để hiển thị.')]));
}
function editMob(map, mob) {
  operationState.mob = {...mob, mapId: map.id};
  const form = byId('mob-form');
  for (const key of ['hp','damage','level','percentDamage','percentPotential','attackMs']) form.elements[key].value = mob[key];
  form.elements.refill.checked = false;
  byId('mob-title').textContent = `${mob.name} · ${map.name} · Ô ${mob.slot}`;
  message('', false, byId('mob-error'));
  byId('mob-dialog').showModal();
}
byId('mob-map-search').addEventListener('input', paintMobMaps);
byId('mob-map-select').addEventListener('change', paintMobs);
opSubmit('mob-form', async () => {
  const form = byId('mob-form').elements;
  const body = {...operationState.mob, refill: form.refill.checked};
  for (const key of ['hp','damage','level','percentDamage','percentPotential','attackMs']) body[key] = Number(form[key].value);
  const result = await api('operations/mobs', body);
  byId('mob-dialog').close(); message(result.message); await readMobs();
}, 'mob-error');

function securityUrl(ip = '') {
  const form = byId('security-search').elements;
  return 'operations/security?' + new URLSearchParams({state: form.state.value, q: form.q.value, account:byId('ip-lookup').elements.account.value, ipPage:operationState.ipPage||1, ip});
}
const policyNames = {default:'Bình thường',custom:'Giới hạn riêng',white:'Whitelist · tin cậy',black:'Blacklist · đã chặn'};
const policyLimit = value => Number(value) === 0 ? 'Không giới hạn' : opCount(value);
function policySummary(limits) {
  if (limits?.mode === 'black') return 'Không cho đăng nhập / đăng ký từ IP';
  if (limits?.mode === 'white') return 'Bỏ giới hạn IP; trạng thái tài khoản vẫn được kiểm tra';
  return `Tổng ${policyLimit(limits?.maxAccounts ?? 5)} · đăng ký ${policyLimit(limits?.maxRegistrations ?? 3)} / 7 ngày · online ${policyLimit(limits?.maxOnline ?? 5)}`;
}
function fillIpPolicy(form, limits = {}) {
  const f=form.elements;
  f.mode.value=limits.mode || 'default';f.maxAccounts.value=limits.maxAccounts ?? 5;
  f.maxRegistrations.value=limits.maxRegistrations ?? 3;f.maxOnline.value=limits.maxOnline ?? 5;
  f.policyDays.value=Number(limits.until)>Date.now()?Math.ceil((Number(limits.until)-Date.now())/86400000):0;
  updateIpPolicyFields(form);
}
function updateIpPolicyFields(form) {
  const f=form.elements, mode=f.mode.value;
  for(const name of ['maxAccounts','maxRegistrations','maxOnline']){f[name].disabled=mode!=='custom';f[name].closest('label').hidden=mode!=='custom';}
  f.policyDays.disabled=mode==='default';
}
function ipPolicyBody(form) {
  const f=form.elements;
  return {mode:f.mode.value,maxAccounts:Number(f.maxAccounts.value),maxRegistrations:Number(f.maxRegistrations.value),maxOnline:Number(f.maxOnline.value),days:Number(f.policyDays.value)};
}
function editIpPolicy(ip, limits, note='') {
  const form=byId('ip-policy-form');form.elements.ip.value=ip;form.elements.note.value=note;
  fillIpPolicy(form,limits);message('',false,byId('ip-policy-error'));form.scrollIntoView({behavior:'smooth',block:'center'});
}
function paintIpPolicies() {
  const filter=byId('ip-policy-filter').value;
  const policies=(operationState.ipPolicies||[]).filter(p=>filter==='all'||(filter==='expired'?p.limits.expired:p.limits.mode===filter));
  byId('security-policies').replaceChildren(...(policies.length?policies.map(p=>row(
    detail(p.ip,`${policyNames[p.limits.mode]}${p.limits.reason?' · '+(opReason[p.limits.reason]||p.limits.reason):''}${p.note?' · '+p.note:''}`),policySummary(p.limits),
    detail(p.limits.expired?'Đã hết hạn':Number(p.limits.until)?opDate(p.limits.until):'Vĩnh viễn',p.updatedBy+(p.limits.origin==='automatic'?' · Tự động':'')),
    button('Chỉnh IP',()=>editIpPolicy(p.ip,p.limits,p.note)))):[emptyRow(4,'Chưa có IP trong bộ lọc này.')]));
}
async function toggleIpAccount(entry,ip) {
  const ban=Number(entry.ban)?0:1;
  if(!confirm(`${ban?'Khóa và đăng xuất':'Mở khóa'} tài khoản ${entry.username} (#${entry.account_id})?`))return;
  const result=await submitAccountEdit({id:Number(entry.account_id),active:Number(entry.active),ban,password:''},async()=>message('Đang chờ xác nhận trạng thái tài khoản…'));
  message(result.message);
  if(!result.commandState||result.commandState==='completed')try{await readSecurity(ip);}catch{message('Đã lưu tài khoản. Bấm Lọc / làm mới để cập nhật danh sách.');}
}
async function readSecurity(ip = operationState.securityIp || '') {
  const seq=operationState.ipSequence=(operationState.ipSequence||0)+1;
  const data=await api(securityUrl(ip));
  if(seq!==operationState.ipSequence)return;
  const recent=(tr,at)=>{
    if(Number(at)>=data.since)tr.classList.add('ip-recent');
    return tr;
  };
  byId('ip-filter-summary').textContent=byId('ip-lookup').elements.account.value.trim()?'Đang xem IP của '+byId('ip-lookup').elements.account.value.trim():'';
  byId('ip-pages').replaceChildren(
    ...(data.ipPage>1?[button('← Trước',()=>showIpPage(data.ipPage-1))]:[]),
    el('span',opCount(data.ipTotal)+' IP · Trang '+data.ipPage),
    ...(data.ipPage*50<data.ipTotal?[button('Tiếp →',()=>showIpPage(data.ipPage+1))]:[])
  );
  operationState.securityIp=ip;operationState.ipPolicies=data.policies||[];
  byId('security-coverage').textContent=data.coverage;
  const totals=Object.fromEntries(data.summary.map(entry=>[entry.state,Number(entry.count)]));
  byId('security-metrics').replaceChildren(...[
    ['Admin chưa xử lý',totals.new||0],['Đã xử lý',totals.resolved||0],['IP trong kết quả',data.ipTotal],
  ].map(([label,value])=>{const card=el('div',label,'ops-metric');card.append(el('strong',opCount(value)));return card;}));
  byId('security-cases').replaceChildren(...(data.cases.length?data.cases.map(entry=>{
    const info=detail(entry.ip,`${entry.username||'Chưa tạo tài khoản'}${entry.account_id?' · #'+entry.account_id:''}`);
    if(entry.note)info.append(el('small',`Ghi chú: ${entry.note}`));
    if(entry.reviewed_by)info.append(el('small',`${entry.reviewed_by} · ${opDate(entry.reviewed_at)}`));
    const level=entry.limits?.mode==='black'?'danger':'warn';
    const reason=detail(opReason[entry.reason]||entry.reason,`${entry.attempts} lần chặn · ${entry.accounts} tài khoản khác nhau / 7 ngày`);
    reason.prepend(opBadge(level==='danger'?'IP trong blacklist':'Cần xem xét',level),document.createTextNode(' '));
    const status=detail(entry.state==='new'?'Admin chưa xử lý':'Đã xử lý',Number(entry.ban)?'Tài khoản đang khóa':'');
    status.append(el('small',`Hiện tại: ${policyNames[entry.limits?.mode||'default']}`),el('small',policySummary(entry.limits)));
    return row(info,reason,opDate(entry.last_seen),status,button('Xem / xử lý',()=>reviewCase(entry)));
  }):[emptyRow(5,'Không có hồ sơ trong bộ lọc này.')]));
  byId('security-ips').replaceChildren(...(data.ips.length?data.ips.map(entry=>{
    const actions=el('div',undefined,'status-tools');actions.append(button('Xem tài khoản',async()=>{await readSecurity(entry.ip);byId('security-ip-detail').scrollIntoView({block:'start'});}),button('Chỉnh IP',()=>editIpPolicy(entry.ip,entry.limits,entry.note||'')));
    const info=detail(entry.ip,`${policyNames[entry.limits?.mode||'default']} · ${policySummary(entry.limits)}`);
    if(entry.matched_login) info.append(el('small','Tài khoản đăng nhập: '+opDate(entry.matched_login)));
    if(entry.matched_register) info.append(el('small','Tài khoản đăng ký: '+opDate(entry.matched_register)));
    info.append(el('small','Hoạt động IP gần nhất: '+opDate(entry.last_seen)));
    return recent(row(info,opBadge(entry.accounts+' / '+entry.recent_accounts,entry.limits?.mode==='black'?'danger':''),entry.registrations,entry.open_cases,actions),entry.matched_login||entry.matched_register?Math.max(entry.matched_login,entry.matched_register):entry.last_seen);
  }):[emptyRow(5,'Chưa có lịch sử IP.')]));
  paintIpPolicies();byId('security-ip-detail').hidden=!ip;
  if(ip){
    byId('security-ip-title').textContent=`Hoạt động của ${ip} · Toàn bộ lịch sử · ${policyNames[data.policy?.mode||'default']}`;
    byId('security-activity').replaceChildren(...(data.activity.length?data.activity.map(entry=>recent(row(
      detail(entry.username||`#${entry.account_id}`,`#${entry.account_id}${Number(entry.ban)?' · Đang khóa':''}`),entry.kind==='register'?'Đăng ký':entry.kind==='login_block'?'Đăng nhập bị chặn':'Đăng nhập',detail(opDate(entry.first_seen),opDate(entry.last_seen)),
      entry.source==='snapshot'?'Snapshot IP gần nhất (một phần)':entry.source,
      entry.username&&entry.active!==null?button(Number(entry.ban)?'Mở khóa tài khoản':'Khóa tài khoản',()=>toggleIpAccount(entry,ip)):'Tài khoản không còn tồn tại'),entry.last_seen)):[emptyRow(5,'Không có lịch sử IP.')]));
  }
}
function updateReviewAction() {
  const form=byId('security-review-form'),f=form.elements,action=f.action.value,policy=['ip-limits','ip-white','ip-black'].includes(action);
  byId('security-case-policy').hidden=!policy;
  for(const control of byId('security-case-policy').querySelectorAll('input,select,button'))control.disabled=!policy;
  if(policy){if(action==='ip-white')f.mode.value='white';if(action==='ip-black')f.mode.value='black';updateIpPolicyFields(form);f.mode.disabled=action!=='ip-limits';}
  byId('security-case-policy').querySelector('[data-ip-presets]').hidden=action!=='ip-limits';
}
function reviewCase(entry) {
  operationState.case=entry;byId('security-review-title').textContent=`Hồ sơ #${entry.id} · ${entry.ip}`;
  byId('security-review-info').textContent=`${entry.username||'Đăng ký chưa thành công'} · ${opReason[entry.reason]||entry.reason}`;
  const form=byId('security-review-form'),f=form.elements;
  f.note.value=entry.note||'';fillIpPolicy(form,entry.limits);
  f.action.value=entry.state==='new'&&(!entry.account_id||entry.limits?.mode==='black')?'ip-limits':entry.state==='new'?'resolve':'reopen';
  for(const option of f.action.options)option.disabled=!entry.account_id&&option.value==='ban';
  byId('security-case-scope').textContent=entry.account_id?'Quy tắc IP áp dụng toàn IP. Khóa/mở tài khoản là thao tác riêng; đánh dấu hồ sơ không tự gỡ blacklist.':'Hồ sơ này chưa có tài khoản được tạo. Lựa chọn khóa tài khoản không áp dụng; hãy chọn Whitelist, Blacklist, Chỉnh IP hoặc Gỡ quy tắc IP.';
  updateReviewAction();message('',false,byId('security-review-error'));byId('security-dialog').showModal();
}
for(const form of [byId('ip-policy-form'),byId('security-review-form')]) {
  form.elements.mode.addEventListener('change',()=>updateIpPolicyFields(form));
  form.querySelectorAll('[data-ip-preset]').forEach(btn=>btn.addEventListener('click',()=>{
    const n=Number(btn.dataset.ipPreset);form.elements.mode.value='custom';form.elements.maxAccounts.value=n;form.elements.maxRegistrations.value=n-1;form.elements.maxOnline.value=n;updateIpPolicyFields(form);
  }));
}
byId('ip-policy-filter').addEventListener('change',paintIpPolicies);
byId('security-review-form').elements.action.addEventListener('change',updateReviewAction);
async function showIpPage(page) {
  operationState.ipPage=page;
  await readSecurity('');
  byId('ip-history').scrollIntoView({block:'start'});
}
opSubmit('ip-lookup',()=>{byId('security-search').elements.q.value='';return showIpPage(1);});
byId('ip-all').addEventListener('click',()=>run(()=>{
  byId('ip-lookup').reset();byId('security-search').elements.q.value='';return showIpPage(1);
}));
opSubmit('security-search',()=>{byId('ip-lookup').reset();operationState.ipPage=1;return readSecurity('');});
byId('security-search').elements.state.addEventListener('change',()=>run(()=>readSecurity()));
opSubmit('ip-policy-form',async()=>{
  const form=byId('ip-policy-form'),body={...ipPolicyBody(form),ip:form.elements.ip.value.trim(),note:form.elements.note.value};
  const result=await submitCommand('security/policy',body,async()=>message('Đang xác nhận quy tắc IP…',false,byId('ip-policy-error')));
  message(result.message,false,byId('ip-policy-error'));
  if(!result.commandState||result.commandState==='completed')try{await readSecurity(body.ip);}catch{message('Đã lưu quy tắc IP. Bấm Lọc / làm mới để tải danh sách.');}
},'ip-policy-error');
opSubmit('security-review-form',async()=>{
  const form=byId('security-review-form'),f=form.elements;
  if(f.action.value==='ban'&&!confirm('Khóa và đăng xuất ngay tài khoản trong hồ sơ?'))return;
  const body={id:Number(operationState.case.id),action:f.action.value,note:f.note.value,days:Number(f.policyDays.value)};
  if(f.action.value==='ip-limits')Object.assign(body,ipPolicyBody(form));
  const result=await submitCommand('security/review',body,async()=>message('Đang chờ server xác nhận xử lý…',false,byId('security-review-error')));
  if(result.commandState&&result.commandState!=='completed'){message(result.message,false,byId('security-review-error'));return;}
  byId('security-dialog').close();message(result.message);
  try{await readSecurity(operationState.case.ip);}catch{message('Đã xử lý hồ sơ. Bấm Lọc / làm mới để tải lại.');}
},'security-review-error');
updateIpPolicyFields(byId('ip-policy-form'));

async function readGiftcodes() {
  operationState.codes = (await api('operations/giftcodes')).codes;
  paintGiftcodes();
}
function giftStatus(code) {
  if (code.state === 'active' && (Number(code.expires) <= Date.now() || Number(code.count) === 0)) return 'expired';
  return code.state;
}
function paintGiftcodes() {
  const query = byId('giftcode-search').value.trim().toLocaleLowerCase('vi');
  const filter = byId('giftcode-filter').value;
  const codes = operationState.codes.filter(code => `${code.code} ${code.note}`.toLocaleLowerCase('vi').includes(query) && (!filter || giftStatus(code) === filter));
  byId('giftcode-rows').replaceChildren(...(codes.length ? codes.map(code => {
    const status = giftStatus(code);
    const actions = el('div', undefined, 'status-tools');
    actions.append(button('Chỉnh', () => editGiftcode(code)), button('Nhân bản', () => editGiftcode(code, true)));
    return row(detail(code.code, `#${code.id} · ${code.rewards.length} phần thưởng${code.note ? ' · ' + code.note : ''}`),
      opBadge(status === 'expired' ? 'Hết hạn / hết lượt' : giftStates[status], status === 'active' ? '' : 'warn'),
      `${Number(code.count) === -1 ? 'Không giới hạn (mã cũ)' : opCount(code.count)} / ${opCount(code.claimed)}`,
      opDate(code.expires), actions);
  }) : [emptyRow(5, 'Không có giftcode trong bộ lọc này.')]));
}
function localDate(value) {
  const date = new Date(value); date.setMinutes(date.getMinutes() - date.getTimezoneOffset()); return date.toISOString().slice(0,16);
}
function editGiftcode(code = null, clone = false) {
  operationState.code = code && !clone ? {...code} : null;
  const form = byId('giftcode-form'); form.reset();
  form.elements.code.value = code ? code.code + (clone ? '_NEW' : '') : '';
  form.elements.code.readOnly = !!code && !clone;
  form.elements.count.value = code ? code.count : 100;
  form.elements.expires.value = localDate(code ? Number(code.expires) : Date.now() + 7 * 86400000);
  form.elements.state.value = clone ? 'draft' : (code?.state || 'draft'); form.elements.note.value = code?.note || '';
  byId('giftcode-title').textContent = code && !clone ? `Chỉnh giftcode #${code.id}` : 'Tạo giftcode';
  byId('giftcode-rewards').replaceChildren();
  for (const reward of code?.rewards || [{id: -1, quantity: 100000, options: []}]) addGiftReward(reward);
  byId('giftcode-item-results').replaceChildren(); message('', false, byId('giftcode-error'));
  byId('giftcode-dialog').showModal();
}
function addGiftReward(reward = {id: -1, quantity: 1, options: [], inheritOptions: true}) {
  if (byId('giftcode-rewards').children.length >= 30) throw new Error('Tối đa 30 dòng phần thưởng.');
  const container = el('div', undefined, 'ops-reward');
  const label = (text, field, className) => { const node = el('label', text, className); node.append(field); return node; };
  const kind = el('select'); kind.dataset.reward = 'kind';
  kind.append(...Object.entries(giftResources).map(([id,name]) => new Option(name,id)), new Option('Vật phẩm / cải trang','item'));
  kind.value = Number(reward.id) < 0 ? reward.id : 'item';
  const template = el('input'); template.type = 'number'; template.min = '0'; template.max = '32767'; template.value = Number(reward.id) >= 0 ? reward.id : ''; template.dataset.reward = 'template'; template.setAttribute('list','giftcode-item-choices');
  const quantity = el('input'); quantity.type = 'number'; quantity.min = '1'; quantity.max = '2147483647'; quantity.required = true; quantity.value = reward.quantity; quantity.dataset.reward = 'quantity';
  const pairs=reward.inheritOptions ? null : (reward.options||[]).map(o=>[o.id,o.param]);
  const options=rewardOptionControl(()=>template.value,pairs,'Vật phẩm giftcode',20);options.dataset.reward='options';
  const templateLabel = label('ID vật phẩm',template), optionLabel = label('Option riêng',options,'ops-options');
  const name = el('div', '', 'ops-reward-name');
  const updateKind = () => { const item = kind.value === 'item'; templateLabel.hidden = !item; optionLabel.hidden = !item; template.required = item; if (!item) name.textContent = giftResources[kind.value]; };
  const updateName = async () => {
    if (kind.value !== 'item' || template.value === '') return;
    const id = Number(template.value);
    try { const result = await api('item?id=' + id); const entry = result.template || result.item || result; name.textContent = entry.name ? `#${id} · ${entry.name}` : `Vật phẩm #${id}`; }
    catch { name.textContent = `Chưa tìm thấy vật phẩm #${id}.`; }
  };
  kind.addEventListener('change', () => { updateKind(); run(updateName); }); template.addEventListener('change', () => run(updateName));
  container.append(label('Loại phần thưởng',kind),templateLabel,label('Số lượng',quantity),optionLabel,button('Xóa dòng',()=>container.remove(),'subtle'),name);
  byId('giftcode-rewards').append(container); updateKind(); if (Number(reward.id) >= 0) run(updateName);
}
function rewardOptions(text) {
  if (!text.trim()) return [];
  return text.split(',').map(entry => {
    if (!/^\s*\d+\s*:\s*\d+\s*$/.test(entry)) throw new Error('Option cần dạng ID:giá trị, ví dụ 50:10,77:20.');
    const [id,param] = entry.split(':').map(Number); return {id,param};
  });
}
opSubmit('giftcode-form', async () => {
  const form = byId('giftcode-form').elements, previous = operationState.code;
  const rewards = [...byId('giftcode-rewards').children].map(container => {
    const field = name => container.querySelector(`[data-reward="${name}"]`);
    const item = field('kind').value === 'item';
    return {id: Number(item ? field('template').value : field('kind').value), quantity: Number(field('quantity').value), options: item ? (field('options').rewardOptions??[]).map(([id,param])=>({id,param})) : [], inheritOptions: item && field('options').rewardOptions===null};
  });
  if (!rewards.length) throw new Error('Hãy thêm ít nhất một phần thưởng.');
  const result = await api('operations/giftcodes', {id: Number(previous?.id || 0), revision: Number(previous?.revision || 0), expectedCount: Number(previous?.count || 0), code: form.code.value, count: Number(form.count.value), expires: new Date(form.expires.value).getTime(), state: form.state.value, note: form.note.value, rewards});
  byId('giftcode-dialog').close(); message(result.message); await readGiftcodes();
}, 'giftcode-error');
byId('giftcode-new').addEventListener('click', () => editGiftcode());
byId('giftcode-add-reward').addEventListener('click', () => run(() => addGiftReward()));
byId('giftcode-search').addEventListener('input', paintGiftcodes);
byId('giftcode-filter').addEventListener('change', paintGiftcodes);
let giftSearchTimer;
byId('giftcode-item-search').addEventListener('input', () => {
  clearTimeout(giftSearchTimer);
  const q = byId('giftcode-item-search').value.trim();
  if (!q) { byId('giftcode-item-results').replaceChildren(); return; }
  giftSearchTimer = setTimeout(() => run(async () => {
    const data = await api('catalog?' + new URLSearchParams({q,kind:'',page:'1'}));
    if (byId('giftcode-item-search').value.trim() !== q) return;
    const items = data.items || [];
    byId('giftcode-item-choices').replaceChildren(...items.map(item => new Option(item.name,item.id)));
    byId('giftcode-item-results').replaceChildren(...items.slice(0,12).map(item => button(`#${item.id} · ${item.name}`, () => addGiftReward({id: Number(item.id), quantity: 1, options: [], inheritOptions: true}))));
    if (!items.length) byId('giftcode-item-results').textContent = 'Không có vật phẩm phù hợp.';
  }), 300);
});
