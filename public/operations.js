'use strict';

const operationViews = ['mobs', 'control', 'security', 'giftcodes'];
const operationState = {maps: [], codes: [], mob: null, case: null, code: null, maintenance: null, maintenanceOffset: 0};
const opDate = value => value ? new Date(Number(value)).toLocaleString('vi-VN') : '—';
const opCount = value => Number(value).toLocaleString('vi-VN');
const opBadge = (text, level = '') => el('span', text, 'ops-badge ' + level);
const opReason = {seven_day_limit: 'Tài khoản thứ 6 trong 7 ngày', registration_limit: 'Đăng ký vượt 5 tài khoản / 7 ngày', online_limit: 'Vượt 5 tài khoản online cùng lúc'};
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
  operationState.maintenance = await api('operations/control');
  if (Number.isFinite(Number(operationState.maintenance.serverTime))) operationState.maintenanceOffset = Date.now() - Number(operationState.maintenance.serverTime);
  paintMaintenance();
}

function paintMaintenance() {
  const control = operationState.maintenance;
  if (!control) return;
  const left = Math.max(0, Number(control.maintenanceUntil) - (Date.now() - operationState.maintenanceOffset));
  byId('maintenance-state').textContent = left > 0
    ? `ĐANG BẢO TRÌ · Còn khoảng ${Math.ceil(left / 60000)} phút · Mở lại lúc ${opDate(control.maintenanceUntil)} · ${control.reason}`
    : 'SERVER ĐANG MỞ · Người chơi có thể đăng nhập. Giới hạn: 5 tài khoản / IP trong 7 ngày và 5 tài khoản online / IP.';
  byId('maintenance-state').classList.toggle('error', left > 0);
  byId('maintenance-open').disabled = !left;
}
setInterval(() => { if (state.view === 'control') paintMaintenance(); }, 10000);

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
  const result = await submitCommand('maintenance', {minutes: Number(form.minutes.value), reason: form.reason.value}, async () => {
    message('Server đã ghi nhận yêu cầu bảo trì, đang lưu và ngắt các phiên.');
    try { await readControl(); } catch { }
  });
  if (!result.commandState || result.commandState === 'completed') {
    operationState.maintenance = result; paintMaintenance();
    message(result.maintenance
      ? `Đã bật bảo trì, ngắt ${result.kicked} phiên. Tự mở lại lúc ${opDate(result.maintenanceUntil)}.`
      : `Đã xử lý yêu cầu; thời hạn bảo trì của lượt này đã hết. Số phiên đã ngắt: ${result.kicked}.`);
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
  return 'operations/security?' + new URLSearchParams({state: form.state.value, q: form.q.value, ip});
}
async function readSecurity(ip = '') {
  const data = await api(securityUrl(ip));
  byId('security-coverage').textContent = data.coverage;
  const totals = Object.fromEntries(data.summary.map(entry => [entry.state, Number(entry.count)]));
  byId('security-metrics').replaceChildren(...[
    ['Admin chưa xử lý', totals.new || 0], ['Đã xử lý', totals.resolved || 0], ['IP có hoạt động · danh sách hiện tại', data.ips.length],
  ].map(([label, value]) => { const card = el('div', label, 'ops-metric'); card.append(el('strong', opCount(value))); return card; }));
  byId('security-cases').replaceChildren(...(data.cases.length ? data.cases.map(entry => {
    const info = detail(entry.ip, `${entry.username || 'Chưa tạo tài khoản'}${entry.account_id ? ' · #' + entry.account_id : ''}`);
    if (entry.note) info.append(el('small', `Ghi chú: ${entry.note}`));
    if (entry.reviewed_by) info.append(el('small', `${entry.reviewed_by} · ${opDate(entry.reviewed_at)}`));
    const level = Number(entry.attempts) >= 20 || Number(entry.accounts) >= 10 ? 'danger' : 'warn';
    const reason = detail(opReason[entry.reason] || entry.reason, `${entry.attempts} lần chặn · ${entry.accounts} tài khoản / 7 ngày`);
    reason.prepend(opBadge(level === 'danger' ? 'Cao' : 'Cần xem xét', level), document.createTextNode(' '));
    const status = detail(entry.state === 'new' ? 'Admin chưa xử lý' : 'Đã xử lý', Number(entry.ban) ? 'Tài khoản đang khóa' : '');
    if (Number(entry.exception_until) > Date.now()) status.append(el('small', `Ngoại lệ tới ${opDate(entry.exception_until)}`));
    return row(info, reason, opDate(entry.last_seen), status, button('Xem / xử lý', () => reviewCase(entry)));
  }) : [emptyRow(5, 'Không có hồ sơ trong bộ lọc này.')]));
  byId('security-ips').replaceChildren(...(data.ips.length ? data.ips.map(entry => row(
    detail(entry.ip, Number(entry.snapshots) ? `${entry.snapshots} tài khoản có dữ liệu snapshot` : ''),
    opBadge(entry.accounts, Number(entry.accounts) >= 5 ? 'warn' : ''), entry.registrations,
    entry.open_cases, button('Xem tài khoản', () => readSecurity(entry.ip)))) : [emptyRow(5, 'Chưa có lịch sử IP. Hãy khởi động server đã cập nhật.')]));
  byId('security-ip-detail').hidden = !ip;
  if (ip) {
    byId('security-ip-title').textContent = `Hoạt động của ${ip} · 7 ngày`;
    byId('security-activity').replaceChildren(...(data.activity.length ? data.activity.map(entry => row(
      detail(entry.username || `#${entry.account_id}`, `#${entry.account_id}${Number(entry.ban) ? ' · Đang khóa' : ''}`),
      entry.kind === 'register' ? 'Đăng ký' : 'Đăng nhập', detail(opDate(entry.first_seen), opDate(entry.last_seen)),
      entry.source === 'snapshot' ? 'Snapshot IP gần nhất (dữ liệu một phần)' : entry.source)) : [emptyRow(4, 'Không có sự kiện còn trong cửa sổ 7 ngày.')]));
  }
}
function reviewCase(entry) {
  operationState.case = entry;
  byId('security-review-title').textContent = `Hồ sơ #${entry.id} · ${entry.ip}`;
  byId('security-review-info').textContent = `${entry.username || 'Đăng ký chưa thành công'} · ${opReason[entry.reason] || entry.reason}`;
  const form = byId('security-review-form').elements;
  form.note.value = entry.note || ''; form.days.value = 7; form.action.value = entry.state === 'new' ? 'resolve' : 'reopen';
  for (const option of form.action.options) option.disabled = !entry.account_id && ['allow','ban','revoke'].includes(option.value);
  message('', false, byId('security-review-error'));
  byId('security-dialog').showModal();
}
opSubmit('security-search', () => readSecurity());
byId('security-search').elements.state.addEventListener('change', () => run(() => readSecurity()));
opSubmit('security-review-form', async () => {
  const form = byId('security-review-form').elements;
  if (form.action.value === 'ban' && !confirm('Khóa và đăng xuất ngay tài khoản trong hồ sơ này?')) return;
  const result = await submitCommand('security/review', {id: Number(operationState.case.id), action: form.action.value, note: form.note.value, days: Number(form.days.value)}, async () => message('Server đang xử lý hồ sơ và phiên tài khoản…', false, byId('security-review-error')));
  if (result.commandState && result.commandState !== 'completed') { message(result.message, false, byId('security-review-error')); return; }
  byId('security-dialog').close(); message(result.message);
  try { await readSecurity(); } catch { message('Đã xử lý hồ sơ. Bấm Làm mới để tải lại danh sách.'); }
}, 'security-review-error');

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
function addGiftReward(reward = {id: -1, quantity: 1, options: []}) {
  if (byId('giftcode-rewards').children.length >= 30) throw new Error('Tối đa 30 dòng phần thưởng.');
  const container = el('div', undefined, 'ops-reward');
  const label = (text, field, className) => { const node = el('label', text, className); node.append(field); return node; };
  const kind = el('select'); kind.dataset.reward = 'kind';
  kind.append(...Object.entries(giftResources).map(([id,name]) => new Option(name,id)), new Option('Vật phẩm / cải trang','item'));
  kind.value = Number(reward.id) < 0 ? reward.id : 'item';
  const template = el('input'); template.type = 'number'; template.min = '0'; template.max = '32767'; template.value = Number(reward.id) >= 0 ? reward.id : ''; template.dataset.reward = 'template'; template.setAttribute('list','giftcode-item-choices');
  const quantity = el('input'); quantity.type = 'number'; quantity.min = '1'; quantity.max = '2147483647'; quantity.required = true; quantity.value = reward.quantity; quantity.dataset.reward = 'quantity';
  const options = el('input'); options.placeholder = '50:10,77:20'; options.value = (reward.options || []).map(opt => `${opt.id}:${opt.param}`).join(','); options.dataset.reward = 'options';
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
    return {id: Number(item ? field('template').value : field('kind').value), quantity: Number(field('quantity').value), options: item ? rewardOptions(field('options').value) : []};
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
    byId('giftcode-item-results').replaceChildren(...items.slice(0,12).map(item => button(`#${item.id} · ${item.name}`, () => addGiftReward({id: Number(item.id), quantity: 1, options: []}))));
    if (!items.length) byId('giftcode-item-results').textContent = 'Không có vật phẩm phù hợp.';
  }), 300);
});
