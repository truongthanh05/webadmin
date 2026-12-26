'use strict';

const workspace = {tables: [], table: null, data: null, page: 1, record: null, creating: false, fields: new Map(), request: 0};
const tableLabels = {
  account: 'Tài khoản game', player: 'Hồ sơ nhân vật', item_template: 'Mẫu item & cải trang',
  item_template_option: 'Option mặc định item', item_option_template: 'Danh mục option',
  part: 'Bộ phận ngoại hình', head_avatar: 'Avatar theo đầu', giftcode: 'Mã quà tặng',
  player_power_path: 'Hướng sức mạnh', player_chan_menh_upgrade: 'Chân mệnh',
  clan: 'Bang hội', shop: 'Cửa hàng', tab_shop: 'Tab cửa hàng', item_shop: 'Hàng trong shop',
  item_shop_option: 'Option hàng bán', boss_admin_config: 'Cấu hình boss',
  lucky_round_config: 'Cấu hình vòng quay', lucky_round_history: 'Lịch sử vòng quay',
  map_template: 'Bản đồ', mob_template: 'Quái vật', npc_template: 'NPC',
  skill_template: 'Kỹ năng', task_main_template: 'Nhiệm vụ chính', settings: 'Thiết lập website',
  web_users: 'Người dùng website', web_orders: 'Đơn hàng website', web_products: 'Sản phẩm website',
  web_payment_methods: 'Phương thức thanh toán', payments: 'Giao dịch ngân hàng',
};
const fieldLabels = {
  NAME: 'Tên vật phẩm', TYPE: 'Loại vật phẩm (cải trang = 5)', id: 'ID bản ghi', gender: 'Hành tinh / giới tính',
  description: 'Mô tả', icon_id: 'ID icon trong túi', part: 'Part mặc định', head: 'Part đầu', body: 'Part thân', leg: 'Part chân',
  power_require: 'Sức mạnh yêu cầu', is_up_to_up: 'Có thể xếp chồng', level: 'Cấp độ', gold: 'Giá vàng', gem: 'Giá ngọc',
  data_inventory: 'Tài nguyên [vàng, ngọc, ruby, coupon]', data_point: 'Chỉ số & sức mạnh (mảng theo source)',
  items_body: 'Trang bị đang mặc', items_bag: 'Túi đồ', items_box: 'Rương đồ', pet: 'Đệ tử',
  data_task: 'Tiến độ nhiệm vụ', skills: 'Kỹ năng nhân vật', data_location: 'Vị trí nhân vật',
};
const orderLabels = {pending_payment: 'Chờ thanh toán', paid: 'Đã thanh toán', pending_delivery: 'Chờ trao quà', completed: 'Hoàn thành', expired: 'Hết hạn', cancelled: 'Đã hủy', failed: 'Thất bại', refund_pending: 'Chờ hoàn tiền', refunded: 'Đã hoàn tiền'};
const numberFormat = new Intl.NumberFormat('vi-VN');
function exactNumber(value) {
  if (value === null || value === undefined) return '—';
  try { return /^-?\d+$/.test(String(value)) ? numberFormat.format(BigInt(value)) : String(value); }
  catch { return String(value); }
}
function heightClass(fraction) { return 'h' + Math.min(100, Math.max(0, Math.ceil(fraction * 10) * 10)); }
function sensitiveColumn(name) { return /password|newpass|token|secret|session|cookie|sitekey|key$/i.test(name); }
function tableGroup(name) {
  if (name.startsWith('web_') || ['settings', 'posts', 'payments', 'napthe'].includes(name)) return 'Website & giao dịch';
  if (/item|part|avatar|shop|giftcode/.test(name)) return 'Vật phẩm & cửa hàng';
  if (/account|player|clan|rank|history/.test(name)) return 'Người chơi & tiến độ';
  return 'Thế giới & cấu hình';
}

async function readWorkbenchView() {
  if (state.view === 'dashboard') return readDashboard();
  if (state.view === 'history') return readAudit();
  if (state.view === 'database') {
    await readTables();
    if (workspace.table) await readRecords(workspace.page);
  }
}
function activateView(view) {
  state.view = view;
  document.querySelectorAll('[data-view]').forEach(node => {
    const selected = node.dataset.view === view;
    node.classList.toggle('selected', selected);
    node.setAttribute('aria-pressed', String(selected));
    byId(node.dataset.view).hidden = !selected;
  });
}
async function readDashboard() {
  byId('dashboard-time').textContent = 'Đang tổng hợp dữ liệu…';
  const data = await api('dashboard');
  state.gameRunning = data.gameRunning;
  byId('dashboard-time').textContent = 'Dữ liệu lưu trong ' + data.database + ' · Cập nhật ' + new Date(data.generatedAt).toLocaleString('vi-VN');
  byId('dashboard-table-count').textContent = data.tableCount;
  const kpis = [
    ['Tài khoản game', data.counts.account, 'Tất cả tài khoản đã tạo', '♙'],
    ['Nhân vật', data.counts.player, 'Hồ sơ đang có trong database', '◉'],
    ['Mẫu vật phẩm', data.counts.item_template, 'Bao gồm trang bị và nguyên liệu', '◇'],
    ['Cải trang', data.costumes, 'Vật phẩm type 5', '✧'],
    ['Bang hội', data.counts.clan, 'Cộng đồng người chơi', '◫'],
    ['Mã quà tặng', data.counts.giftcode, 'Tổng số mã, gồm cả hết hạn', '⌘'],
    ['Đơn hàng website', data.counts.web_orders, 'Tất cả trạng thái đơn', '▤'],
    ['Tổng nạp ghi nhận', data.accounts.totalTopup, 'Tổng account.tongnap · VND', '↗'],
  ];
  byId('dashboard-kpis').replaceChildren(...kpis.map(([label, value, note, symbol]) => {
    const box = el('div', undefined, 'kpi');
    box.append(el('span', symbol, 'kpi-icon'), el('span', label, 'kpi-label'), el('strong', exactNumber(value)), el('small', note));
    return box;
  }));
  const maximum = Math.max(1, ...Object.values(data.days).flatMap(day => [Number(day.accounts), Number(day.players)]));
  byId('signup-chart').replaceChildren(...Object.entries(data.days).map(([day, values]) => {
    const group = el('div', undefined, 'bar-group');
    for (const [key, label] of [['accounts', 'Tài khoản'], ['players', 'Nhân vật']]) {
      const bar = el('div', undefined, 'chart-bar ' + (key === 'players' ? 'second ' : '') + heightClass(Number(values[key]) / maximum));
      bar.title = `${day} · ${label}: ${values[key]}`; group.append(bar);
    }
    group.append(el('small', day.slice(8) + '/' + day.slice(5, 7))); return group;
  }));
  const totalPlayers = Math.max(1, Number(data.counts.player || 0));
  byId('race-chart').replaceChildren(...data.races.map(entry => {
    const block = el('div', undefined, 'race-line'), heading = el('div', undefined, 'section-head');
    heading.append(el('span', races[entry.gender] || 'Khác'), el('strong', exactNumber(entry.n)));
    const track = el('div', undefined, 'race-track'); track.append(el('span', undefined, heightClass(Number(entry.n) / totalPlayers)));
    block.append(heading, track); return block;
  }));
  const summaryRow = (label, value) => { const div = el('div'); div.append(el('span', label), el('strong', value)); return div; };
  byId('account-summary').replaceChildren(summaryRow('Đã kích hoạt', exactNumber(data.accounts.active || '0')), summaryRow('Đang khóa', exactNumber(data.accounts.banned || '0')), summaryRow('Quản trị viên game', exactNumber(data.accounts.admins || '0')), summaryRow('Số dư tài khoản (VND)', exactNumber(data.accounts.balance || '0')));
  byId('power-ranking').replaceChildren(...(data.leaders.length ? data.leaders.map((entry, i) => row(i + 1, button(entry.name, () => openRecordByKey('player', {id: String(entry.id)}), 'subtle'), races[entry.gender] || 'Khác', exactNumber(entry.power))) : [emptyRow(4, 'Chưa có nhân vật.')]));
  byId('order-summary').replaceChildren(...(data.orders.length ? data.orders.map(entry => summaryRow((orderLabels[entry.status] || entry.status) + ' · ' + exactNumber(entry.n) + ' đơn', exactNumber(entry.total) + ' đ')) : [el('p', 'Chưa có đơn hàng hoặc database chưa có bảng đơn hàng.', 'muted')]));
  const shortcuts = ['player', 'item_template', 'item_template_option', 'part', 'head_avatar', 'giftcode', 'player_power_path', 'web_products'];
  byId('quick-tables').replaceChildren(...shortcuts.map(name => {
    const node = button(tableLabels[name], () => openTable(name)); node.append(el('small', name)); return node;
  }));
}

async function readTables() {
  const data = await api('tables'); workspace.tables = data.tables; renderTableList();
}
function renderTableList() {
  const search = byId('table-search').value.trim().toLowerCase();
  const groups = new Map();
  for (const table of workspace.tables) {
    if (!`${table.name} ${tableLabels[table.name] || ''}`.toLowerCase().includes(search)) continue;
    const group = tableGroup(table.name); if (!groups.has(group)) groups.set(group, []); groups.get(group).push(table);
  }
  const nodes = [];
  for (const [group, tables] of groups) {
    nodes.push(el('div', group, 'table-group-label'));
    for (const table of tables) {
      const node = button(table.name, () => openTable(table.name), table.name === workspace.table ? 'selected' : '');
      node.title = (tableLabels[table.name] || table.name) + ' · Số hàng ước tính: ' + exactNumber(table.estimatedRows);
      nodes.push(node);
    }
  }
  byId('table-list').replaceChildren(...(nodes.length ? nodes : [el('p', 'Không tìm thấy bảng.', 'muted')]));
}
async function openTable(table, options = {}) {
  activateView('database');
  if (!workspace.tables.length) await readTables();
  if (!workspace.tables.some(entry => entry.name === table)) throw new Error('Database hiện tại chưa có bảng ' + table);
  workspace.table = table; workspace.data = null; workspace.page = 1;
  byId('db-search').reset();
  await readRecords(1, options); renderTableList();
}
async function readRecords(page = 1, options = {}) {
  if (!workspace.table) return;
  const request = ++workspace.request;
  const query = new URLSearchParams(new FormData(byId('db-search')));
  query.set('table', workspace.table); query.set('page', page); query.set('limit', '30');
  for (const key of ['field', 'sort']) if (!query.get(key) || !workspace.data) query.delete(key);
  if (options.field) query.set('field', options.field);
  if (options.q !== undefined) query.set('q', options.q);
  if (options.mode) query.set('mode', options.mode);
  byId('db-table-title').textContent = workspace.table + ' · Đang tải…';
  const data = await api('records?' + query);
  if (request !== workspace.request) return;
  const firstLoad = !workspace.data;
  workspace.data = data; workspace.page = data.page;
  const schema = data.schema;
  if (firstLoad) {
    for (const id of ['db-field', 'db-sort']) byId(id).replaceChildren(...schema.columns.map(column => new Option(column.name, column.name)));
    const defaultField = schema.primary[0] || schema.columns[0].name;
    byId('db-field').value = query.get('field') || defaultField; byId('db-sort').value = query.get('sort') || defaultField;
  }
  if (options.q !== undefined) byId('db-search').elements.q.value = options.q;
  if (options.mode) byId('db-search').elements.mode.value = options.mode;
  byId('db-table-title').textContent = tableLabels[schema.table] || schema.table;
  byId('db-meta').textContent = schema.table + ' · ' + exactNumber(data.total) + ' bản ghi · ' + schema.columns.length + ' cột · ' + schema.engine + ' · Khóa: ' + (schema.primary.join(', ') || 'so khớp toàn bộ dòng');
  byId('db-create').disabled = !schema.writable || state.gameRunning;
  byId('db-export').disabled = !data.rows.length;
  byId('db-write-note').textContent = !schema.writable ? 'Chỉ xem và xuất dữ liệu. Để điều chỉnh ví, dùng Quản lý Coin.' : state.gameRunning ? 'Server đang chạy: có thể xem dữ liệu. Dừng server rồi bấm Làm mới để thêm/sửa/xóa trực tiếp.' : 'Server đã dừng. Có thể thêm/sửa/xóa; bản trước sửa được lưu trong lịch sử cục bộ. Khởi động lại server để nạp thay đổi.';
  // Keep large JSON columns in the editor, with all columns visible in the schema below.
  const preferred = ['id', 'name', 'NAME', 'username', 'TYPE', 'gender', 'template_id', 'option_id', 'param', 'icon_id', 'head', 'body', 'leg', 'status', 'code', 'total_vnd'];
  const names = schema.columns.map(column => column.name);
  const shown = [...new Set([...schema.primary, ...preferred.filter(name => names.includes(name)), ...names])].slice(0, 9);
  const head = el('tr'); shown.forEach(name => head.append(el('th', name))); head.append(el('th', 'Thao tác')); byId('db-head').replaceChildren(head);
  const rows = data.rows.map(entry => {
    const tr = row(...shown.map(name => {
      const value = entry.values[name];
      if (sensitiveColumn(name) && value) return '••••••••';
      const text = value === null ? 'NULL' : String(value);
      return text.length > 90 ? text.slice(0, 90) + '…' : text;
    }), button('Mở / sửa', () => openRecordByKey(schema.table, entry.key)));
    tr.lastElementChild.classList.add('record-actions'); return tr;
  });
  byId('db-rows').replaceChildren(...(rows.length ? rows : [emptyRow(shown.length + 1, 'Không có dữ liệu phù hợp.')]));
  byId('db-prev').disabled = data.page <= 1;
  byId('db-next').disabled = data.page * data.limit >= Number(data.total);
  byId('db-page').textContent = 'Trang ' + data.page + ' · ' + exactNumber(data.total) + ' bản ghi';
  byId('db-schema').replaceChildren(...schema.columns.map(column => {
    const target = schema.references.find(reference => reference.name === column.name);
    return row(column.name + (schema.primary.includes(column.name) ? ' · PK' : ''), column.definition, column.nullable, column.defaultValue ?? 'NULL / không có', target ? `${target.targetTable}.${target.targetColumn}` : '—');
  }));
}
async function openRecordByKey(table, key) {
  const result = await api('record', {table, key});
  paintRecord(result, false);
}
function paintRecord(record, creating, clone = false) {
  workspace.record = record; workspace.creating = creating; workspace.fields.clear();
  const {schema} = record;
  byId('record-form').reset(); message('', false, byId('record-error'));
  byId('record-title').textContent = (creating ? 'Tạo mới · ' : 'Chỉnh sửa · ') + (tableLabels[schema.table] || schema.table);
  byId('record-subtitle').textContent = schema.table + ' / ' + schema.columns.length + ' trường';
  byId('record-confirm').placeholder = schema.table;
  const hints = schema.table === 'item_template' ? 'Cải trang dùng TYPE=5. head/body/leg là ID part, icon_id là ID ảnh. Tạo dòng DB chưa tạo ảnh/layout mới; cần có tài nguyên tương ứng trên server và client.' : schema.table === 'player' ? 'Dữ liệu game dùng các mảng theo thứ tự của source. Giữ cấu trúc JSON, chỉ đổi trường cần thiết. Có thể dùng màn Tài khoản & nhân vật để chỉnh chỉ số và cấp đồ dễ hơn.' : 'Bật “Ghi trường này” để gửi giá trị. Trường bỏ chọn khi tạo sẽ dùng mặc định của database. Sửa trực tiếp cần dừng server.';
  byId('record-hint').textContent = state.gameRunning ? 'Server đang chạy: đang ở chế độ xem. Dừng server, làm mới rồi mở lại để chỉnh. ' + hints : hints;
  const fields = schema.columns.map(column => {
    const oldValue = record.values?.[column.name];
    const generated = /(?:VIRTUAL|STORED) GENERATED/i.test(column.extra);
    const auto = /auto_increment/i.test(column.extra);
    const isText = /text|json|blob/i.test(column.type) || String(oldValue ?? '').length > 200;
    const box = el('div', undefined, 'record-field' + (isText ? ' wide' : ''));
    const header = el('div', undefined, 'field-header');
    const label = el('label', (fieldLabels[column.name] || column.name) + (fieldLabels[column.name] ? ' · ' + column.name : ''));
    const inputId = 'record-value-' + workspace.fields.size; label.htmlFor = inputId; header.append(label);
    const input = el(isText ? 'textarea' : 'input'); input.id = inputId; input.autocomplete = 'off';
    if (!isText) input.type = sensitiveColumn(column.name) ? 'password' : 'text';
    if (/int|decimal|numeric/i.test(column.type)) input.inputMode = 'decimal';
    input.value = oldValue ?? (creating && column.defaultValue !== null && !/current_timestamp|^\(.+\)$/i.test(column.defaultValue) ? column.defaultValue : '');
    if (isText) { const check = button('Kiểm tra JSON', () => { JSON.parse(input.value); message('JSON hợp lệ. Nội dung chưa được lưu.', false, byId('record-error')); }); header.append(check); }
    if (sensitiveColumn(column.name) && !isText) header.append(button('Hiện / ẩn', () => { input.type = input.type === 'password' ? 'text' : 'password'; }));
    const controls = el('div', undefined, 'field-controls');
    const enabled = el('input'); enabled.type = 'checkbox'; enabled.checked = !creating || (column.nullable !== 'YES' && column.defaultValue === null && !auto && !generated);
    if (clone && !auto) enabled.checked = !generated;
    if (auto && creating) { enabled.checked = false; input.value = ''; }
    const includeLabel = el('label', undefined, 'check'); includeLabel.append(enabled, document.createTextNode('Ghi trường này')); controls.append(includeLabel);
    const nil = el('input'); nil.type = 'checkbox'; nil.checked = oldValue === null; nil.disabled = column.nullable !== 'YES';
    if (column.nullable === 'YES') { const nullLabel = el('label', undefined, 'check'); nullLabel.append(nil, document.createTextNode('NULL')); controls.append(nullLabel); }
    const sync = () => { input.disabled = !enabled.checked || nil.checked || state.gameRunning || !schema.writable || generated; };
    enabled.disabled = generated || state.gameRunning || !schema.writable;
    if (state.gameRunning || !schema.writable) nil.disabled = true;
    enabled.addEventListener('change', sync); nil.addEventListener('change', sync); sync();
    const info = `${column.definition} · ${column.nullable === 'YES' ? 'Nhận NULL' : 'Bắt buộc'} · ${auto ? 'ID tự tăng' : 'Mặc định: ' + (column.defaultValue ?? 'không có')}`;
    box.append(header, input, controls, el('small', info));
    workspace.fields.set(column.name, {column, input, enabled, nil, before: oldValue});
    return box;
  });
  byId('record-fields').replaceChildren(...fields);
  byId('record-delete').hidden = creating;
  byId('record-clone').hidden = creating;
  byId('record-save').disabled = state.gameRunning || !schema.writable;
  byId('record-delete').disabled = state.gameRunning || !schema.writable;
  if (!byId('record-dialog').open) byId('record-dialog').showModal();
}
async function createRecord(clone = false) {
  const source = clone ? workspace.record : {schema: workspace.data.schema, values: {}};
  paintRecord(source, true, clone);
}
async function saveRecord(remove = false) {
  const record = workspace.record, values = {};
  for (const [name, field] of workspace.fields) {
    if (!field.enabled.checked || /(?:VIRTUAL|STORED) GENERATED/i.test(field.column.extra)) continue;
    const value = field.nil.checked ? null : field.input.value;
    if (workspace.creating || value !== field.before) values[name] = value;
  }
  if (!remove && !Object.keys(values).length) throw new Error('Chưa chọn hoặc thay đổi trường nào.');
  if (remove && !confirm('Xóa bản ghi này? Các dòng liên kết có thể bị xóa theo ràng buộc của database.')) return;
  const buttons = [...byId('record-form').querySelectorAll('button')];
  buttons.forEach(node => { node.disabled = true; });
  try {
    const result = await api('record/' + (remove ? 'delete' : 'save'), {table: record.schema.table, key: record.key, revision: record.revision, create: workspace.creating, values, confirm: byId('record-confirm').value});
    byId('record-dialog').close(); message(result.message);
    if (workspace.table === record.schema.table) await readRecords(workspace.page);
  } finally { buttons.forEach(node => { node.disabled = false; }); }
}
function exportPage() {
  if (!workspace.data) return;
  // Prefix spreadsheet formulas; CSV is an operator export, never an executable payload.
  const cell = value => { let text = String(value ?? ''); if (/^[=+\-@\t\r\n]/.test(text)) text = "'" + text; return '"' + text.replaceAll('"', '""') + '"'; };
  const columns = workspace.data.schema.columns.map(column => column.name);
  const lines = [columns, ...workspace.data.rows.map(entry => columns.map(name => entry.values[name]))];
  const blob = new Blob(['\ufeff', lines.map(values => values.map(cell).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'});
  const url = URL.createObjectURL(blob), a = el('a'); a.href = url; a.download = workspace.table + '-page-' + workspace.page + '.csv'; a.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);
}
async function readAudit() {
  const {events} = await api('audit');
  const labels = {create: 'Tạo bản ghi', update: 'Sửa bản ghi', delete: 'Xóa bản ghi', 'give-item': 'Cấp vật phẩm'};
  byId('audit-rows').replaceChildren(...(events.length ? events.map(entry => row(new Date(entry.time).toLocaleString('vi-VN'), entry.adminUser ? 'Quản trị ' + entry.adminUser : '—', labels[entry.operation] || entry.operation, entry.table || entry.path || '—', entry.id)) : [emptyRow(5, 'Chưa có thay đổi nào được ghi nhận.')]));
}

byId('dashboard-refresh').addEventListener('click', () => run(readDashboard));
byId('audit-refresh').addEventListener('click', () => run(readAudit));
byId('table-search').addEventListener('input', renderTableList);
byId('db-search').addEventListener('submit', event => { event.preventDefault(); run(() => readRecords(1)); });
byId('db-prev').addEventListener('click', () => run(() => readRecords(workspace.page - 1)));
byId('db-next').addEventListener('click', () => run(() => readRecords(workspace.page + 1)));
byId('db-create').addEventListener('click', () => run(() => createRecord()));
byId('db-export').addEventListener('click', exportPage);
byId('record-form').addEventListener('submit', event => { event.preventDefault(); run(() => saveRecord(), byId('record-error')); });
byId('record-delete').addEventListener('click', () => run(() => saveRecord(true), byId('record-error')));
byId('record-clone').addEventListener('click', () => run(() => createRecord(true), byId('record-error')));
document.querySelectorAll('[data-open-table]').forEach(node => node.addEventListener('click', () => run(() => openTable(node.dataset.openTable))));
document.querySelectorAll('[data-new-table]').forEach(node => node.addEventListener('click', () => run(async () => { await openTable(node.dataset.newTable); await createRecord(); })));
byId('player-advanced').addEventListener('click', () => run(async () => { if (state.player) await openRecordByKey('player', {id: String(state.player.id)}); }));
byId('give-item').addEventListener('click', () => run(async () => {
  if (!state.player) throw new Error('Hãy chọn nhân vật trước.');
  await readStatus();
  await readPlayer(state.player.id);
  byId('give-form').reset(); message('', false, byId('give-error'));
  byId('give-context').textContent = state.player.name + ' · #' + state.player.id;
  byId('give-mode-note').textContent = state.gameRunning
    ? 'Server ghi nhận lượt cấp rồi tự xử lý. Trạng thái Đã nhận xuất hiện khi cấp xong; offline hoặc đang giao dịch sẽ chờ. Không cần đăng xuất.'
    : 'Server đã dừng: cấp vào bản lưu database. Nhân vật sẽ nhận khi game mở lại.';
  workspace.giveAttempt = null;
  byId('give-dialog').showModal();
}));
byId('give-form').addEventListener('submit', event => {
  event.preventDefault();
  if (workspace.giveSending) return;
  const submit = event.currentTarget.querySelector('button.primary');
  workspace.giveSending = true; submit.disabled = true;
  run(async () => {
    const form = event.currentTarget, values = Object.fromEntries(new FormData(form));
    const body = {id: state.player.id, templateId: values.templateId, quantity: values.quantity, bag: values.bag, revision: state.player.inventoryRevision};
    const options = values.options.trim();
    if (options) {
      if (!/^\d+:\d+(?:\s*,\s*\d+:\d+)*$/.test(options)) throw new Error('Option cần dạng ID:giá trị, ví dụ 50:10,77:5.');
      body.options = options.split(',').map(value => value.trim().split(':').map(Number));
    }
    const signature = JSON.stringify({...body, revision: undefined});
    if (!workspace.giveAttempt || workspace.giveAttempt.signature !== signature) workspace.giveAttempt = {...mutationAttempt('grant-' + body.id, {...body, revision: undefined}), signature};
    body.requestId = workspace.giveAttempt.requestId;
    let result;
    try { result = await api('player/give', body); }
    catch (error) {
      if (!error.uncertain) throw error;
      result = {requestId: body.requestId, id: body.id, deliveryState: 'unconfirmed', message: error.message};
    }
    const receiptPath = 'player/grant?' + new URLSearchParams({id: body.id, requestId: body.requestId});
    if (result.deliveryState === 'unconfirmed') result = await awaitReceipt(receiptPath, 'deliveryState', result, async () => {
      message('Đang kiểm tra biên nhận cấp đồ bằng cùng mã lượt; chưa gửi lượt cấp mới.', false, byId('give-error'));
    }, 20, ['queued']);
    if (result.deliveryState === 'failed') { clearMutation('grant-' + body.id); workspace.giveAttempt = null; throw new Error(result.message); }
    if (result.deliveryState === 'unconfirmed') { message(result.message, false, byId('give-error')); return; }
    clearMutation('grant-' + body.id); workspace.giveAttempt = null; byId('give-dialog').close(); message(result.message);
    if (result.deliveryState === 'queued') {
      showGrantReceipt(result);
      void watchGrantReceipt(receiptPath, result).catch(error => message(error.message, true));
    } else await refreshGrantedPlayer(body.id);
  }, byId('give-error')).finally(() => { workspace.giveSending = false; submit.disabled = false; });
});

function showGrantReceipt(receipt) {
  if (state.player?.id !== Number(receipt.id)) return;
  state.player.grants = [receipt, ...(state.player.grants || []).filter(row => row.requestId !== receipt.requestId)];
  renderGrantHistory(state.player.grants);
}
async function refreshGrantedPlayer(id) {
  if (state.player?.id !== Number(id)) return;
  try { await readPlayer(Number(id)); }
  catch { message('Lượt cấp đã được ghi nhận. Chưa tải lại được kho; bấm Làm mới để xem.', false); }
}
async function watchGrantReceipt(path, receipt) {
  const result = await awaitReceipt(path, 'deliveryState', receipt, async current => showGrantReceipt(current), 60);
  showGrantReceipt(result);
  if (result.deliveryState === 'applied') { message(result.message); await refreshGrantedPlayer(result.id); }
  if (result.deliveryState === 'failed') message(result.message, true);
}

function newGrantId() {
  if (crypto.randomUUID) return crypto.randomUUID();
  const bytes = crypto.getRandomValues(new Uint8Array(16)); bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
  const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
}

function renderGrantHistory(entries) {
  const output = byId('grant-history');
  output.replaceChildren(); if (!entries.length) return;
  output.append(el('h3', 'Các lượt cấp gần đây'));
  const table = el('table');
  for (const entry of entries) {
    const status = {applied: 'Đã nhận', queued: 'Chờ nhận', failed: 'Không cấp được'}[entry.deliveryState] || entry.deliveryState;
    const context = detail(`#${entry.templateId} × ${entry.quantity}`, entry.message);
    table.append(row(context, bagNames[entry.bag] || entry.bag, status));
  }
  output.append(table);
}
