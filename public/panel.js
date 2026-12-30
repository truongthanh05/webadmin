'use strict';

const byId = (id) => document.getElementById(id);
const csrf = document.querySelector('meta[name="panel-csrf"]').content;
const races = ['Trái Đất', 'Namek', 'Xayda'];
const bagNames = {items_body: 'Đang trang bị', items_bag: 'Túi đồ', items_box: 'Rương'};
const quickOptions = new Map([
  [6, 'HP cộng số'], [77, 'HP cộng %'], [22, 'HP cộng nghìn'],
  [7, 'KI cộng số'], [103, 'KI cộng %'], [23, 'KI cộng nghìn'],
  [0, 'Sức đánh cộng số'], [50, 'Sức đánh cộng %'], [47, 'Giáp cộng số'],
  [14, 'Chí mạng cộng điểm %'], [5, 'Sức đánh chí mạng cộng %'],
  [108, 'Né đòn cộng điểm %'], [95, 'Hút HP theo % sát thương'], [96, 'Hút KI theo % sát thương'],
]);
const state = {view: 'dashboard', gameRunning: true, player: null, page: 1, item: null, account: null, target: null};
let optionCatalog;
let bosses = [];
let bossSkills = [];
let spawnMapChoices = [];
let selectedSpawnMaps = [];
let selectedBoss = null;
let respawningBoss = false;
let shops = [];
let selectedShop = null;
let selectedShopTab = null;
let shopStock = null;
let shopListing = null;
const shopCurrencies = {0: 'Vàng', 1: 'Ngọc xanh', 3: 'Hồng ngọc', 4: 'Coupon', 5: 'Thỏi vàng'};
const bossStatInputs = {hp: 'bossHp', mp: 'bossMp', damage: 'bossDamage', armor: 'bossArmor', crit: 'bossCrit'};
const percent = new Intl.NumberFormat('vi-VN', {maximumFractionDigits: 2});

function el(tag, label, className) {
  const node = document.createElement(tag);
  if (label !== undefined) node.textContent = label;
  if (className) node.className = className;
  return node;
}

function button(label, action, className) {
  const node = el('button', label, className);
  node.type = 'button';
  node.addEventListener('click', () => run(action));
  return node;
}

function message(label, error = false, output = byId('notice')) {
  output.textContent = label || '';
  output.hidden = !label;
  output.classList.toggle('error', error);
}

async function run(action, output) {
  try { await action(); }
  catch (error) { message(error.message, true, output); }
}

async function api(path, body) {
  let result;
  try {
    result = await fetch('/api/' + path, body === undefined ? undefined : {
      method: 'POST', headers: {'Content-Type': 'application/json', 'X-Panel-CSRF': csrf}, body: JSON.stringify(body),
    });
  } catch {
    const error = new Error('Chưa nhận được phản hồi từ web. Đang kiểm tra xác nhận của yêu cầu.');
    error.uncertain = body !== undefined; throw error;
  }
  if (result.status === 401) location.reload();
  let data;
  try {
    const raw = await result.text();
    data = JSON.parse(raw);
    if (!data || typeof data !== 'object' || Array.isArray(data)) throw new Error();
  } catch {
    const error = new Error('Phản hồi web chưa đầy đủ. Chưa thể kết luận yêu cầu thất bại; hãy kiểm tra biên nhận.');
    error.uncertain = body !== undefined; throw error;
  }
  if (!result.ok) {
    const error = new Error(data.error || 'Thao tác chưa thực hiện được.');
    error.uncertain = !!data.uncertain; error.status = result.status; throw error;
  }
  return data;
}

function mutationAttempt(key, body) {
  const signature = JSON.stringify(body);
  let saved;
  try { saved = JSON.parse(sessionStorage.getItem('nro-pending-' + key)); } catch { /* private storage unavailable */ }
  if (!saved || saved.signature !== signature) saved = {signature, requestId: newGrantId()};
  try { sessionStorage.setItem('nro-pending-' + key, JSON.stringify(saved)); } catch { }
  return saved;
}
function clearMutation(key) { try { sessionStorage.removeItem('nro-pending-' + key); } catch { } }

const accountEditsInMemory = new Map();
async function submitAccountEdit(values, pending) {
  const body = {id: Number(values.id), active: Number(values.active), ban: Number(values.ban), password: values.password || ''};
  const key = 'account-' + body.id;
  let attempt;
  if (body.password) {
    // A password must not be stored in sessionStorage as part of a retry signature.
    const signature = JSON.stringify(body), saved = accountEditsInMemory.get(key);
    attempt = saved?.signature === signature ? saved : {signature, requestId: newGrantId()};
    accountEditsInMemory.set(key, attempt);
  } else attempt = mutationAttempt(key, body);
  let result;
  try { result = await api('accounts/edit', {...body, requestId: attempt.requestId}); }
  catch (error) {
    if (!error.uncertain) throw error;
    result = {requestId: attempt.requestId, commandState: 'unconfirmed', message: error.message};
  }
  if (result.commandState) result = await awaitReceipt('operations/receipt?requestId=' + attempt.requestId, 'commandState', result, pending);
  if (!result.commandState || ['completed','failed'].includes(result.commandState)) { clearMutation(key); accountEditsInMemory.delete(key); }
  if (result.commandState === 'failed') throw new Error(result.message);
  return result;
}

async function awaitReceipt(path, field, initial, pending, attempts = 120, accepted = []) {
  let result = initial;
  for (let i = 0; i < attempts; i++) {
    if (result && (accepted.includes(result[field]) || !['queued','running','unconfirmed'].includes(result[field]))) return result;
    if (pending) await pending(result);
    await new Promise(resolve => setTimeout(resolve, 1000));
    try { result = await api(path); } catch (error) { if (error.status === 401) throw error; }
  }
  return result;
}

// Keep this user's lease while the panel is open. Other keys have independent leases.
setInterval(() => {
  api('auth/heartbeat', {}).catch(error => message(error.message, true));
}, 45000);

function row(...values) {
  const tr = el('tr');
  for (const value of values) {
    const td = el('td');
    td.append(value instanceof Node ? value : String(value ?? ''));
    tr.append(td);
  }
  return tr;
}

function emptyRow(count, label) {
  const tr = row(label);
  tr.firstElementChild.colSpan = count;
  tr.firstElementChild.className = 'muted';
  return tr;
}

function detail(title, subtitle) {
  const block = el('div', title);
  if (subtitle) block.append(el('small', subtitle));
  return block;
}

async function readShops() {
  const {shops: rows} = await api('shops');
  const grouped = new Map();
  for (const entry of rows) {
    if (!grouped.has(entry.id)) grouped.set(entry.id, {...entry, tabs: []});
    grouped.get(entry.id).tabs.push({id: Number(entry.tab_id), name: entry.tab});
  }
  shops = [...grouped.values()];
  renderShops();
  const selected = shops.find(({id}) => id === selectedShop);
  if (selected) await selectShop(selected, selectedShopTab);
}

function renderShops() {
  const query = byId('shop-search').value.trim().toLocaleLowerCase('vi');
  const rows = shops.filter((shop) => `${shop.npc} ${shop.tag} ${shop.id}`.toLocaleLowerCase('vi').includes(query))
    .map((shop) => row(detail(shop.npc, `${shop.tag} · ${shop.tabs.length} tab`),
      button('Mở', () => selectShop(shop), shop.id === selectedShop ? 'primary' : undefined)));
  byId('shop-rows').replaceChildren(...(rows.length ? rows : [emptyRow(2, 'Không tìm thấy cửa hàng.')]));
}

async function selectShop(shop, tabId) {
  selectedShop = shop.id;
  byId('shop-name').textContent = `${shop.npc} · ${shop.tag}`;
  const picker = byId('shop-tab');
  picker.replaceChildren(...shop.tabs.map(({id, name}) => new Option(name, id)));
  if (shop.tabs.some(({id}) => id === tabId)) picker.value = tabId;
  byId('shop-placeholder').hidden = true;
  byId('shop-detail').hidden = false;
  renderShops();
  await readShopStock(Number(picker.value));
}

async function readShopStock(tabId) {
  selectedShopTab = tabId;
  shopStock = null;
  byId('shop-add-listing').disabled = true;
  byId('shop-listing-rows').replaceChildren();
  byId('shop-tab-note').hidden = true;
  const stock = await api('shop/tab?id=' + tabId);
  if (selectedShopTab !== tabId) return;
  shopStock = stock;
  const {tab, items} = stock;
  byId('shop-add-listing').disabled = tab.readOnly;
  byId('shop-tab-note').hidden = !tab.readOnly && tab.priceKind !== 'potential' && Number(tab.storage) === tabId;
  byId('shop-tab-note').textContent = tab.readOnly ? 'Tab này hiển thị nội dung danh hiệu theo nhân vật.'
    : 'Giá học lấy theo kỹ năng. Quy Lão và Uron dùng chung danh sách sách ở tab này.';
  const rows = items.map((item) => {
    const status = Number(item.is_sell) ? `#${item.temp_id}` : `#${item.temp_id} · Đang ẩn`;
    const price = item.priceLocked ? (tab.priceKind === 'potential' ? 'Theo kỹ năng' : 'Theo số ô hiện tại')
      : `${percent.format(item.cost ?? 0)} ${tab.priceKind === 'material' ? `· icon #${item.icon_spec}`
        : tab.priceKind === 'voucher' ? 'Ngọc xanh + phiếu' : shopCurrencies[item.type_sell] ?? ''}`;
    const edit = tab.readOnly ? '' : button('Sửa', () => openShopListing(item));
    return row(withItemIcon(item.icon_id, detail(item.name ?? 'Mẫu đã xóa', status)), price, item.quantity, edit);
  });
  byId('shop-listing-rows').replaceChildren(...(rows.length ? rows : [emptyRow(4, 'Tab chưa có vật phẩm.')]));
}

function findShopListingItem() {
  const form = byId('shop-item-search');
  form.reset();
  message('', false, form.querySelector('[data-error]'));
  byId('shop-item-rows').replaceChildren();
  byId('shop-item-dialog').showModal();
}

async function searchShopListingItem() {
  const query = byId('shop-item-search').elements.q.value.trim();
  if (!query || !shopStock) return;
  const {tab} = shopStock;
  const {items, more} = await api('catalog?q=' + encodeURIComponent(query));
  const allowed = items.filter((item) => item.name?.trim() && Number(item.type) !== 22
    && (tab.priceKind !== 'potential' || Number(item.type) === 7)
    && (!tab.tag.startsWith('BUA_') || Number(item.type) === 13)
    && (tab.tag !== 'SANTA_HEAD' || Number(item.type) === 5));
  const rows = allowed.map((item) => row(withItemIcon(item.icon_id, detail(item.name, `#${item.id}`)), button('Chọn', () => {
    byId('shop-item-dialog').close();
    openShopListing(null, item);
  })));
  if (more) rows.push(emptyRow(2, 'Tìm theo ID hoặc nhập tên cụ thể hơn.'));
  byId('shop-item-rows').replaceChildren(...(rows.length ? rows : [emptyRow(2, 'Không tìm thấy vật phẩm phù hợp.')]));
}

function openShopListing(listing, found) {
  const {tab, items} = shopStock;
  const itemId = Number(listing?.temp_id ?? found?.id);
  const type = Number(listing?.type ?? found?.type ?? -1);
  const material = tab.priceKind === 'material';
  const priceLocked = listing?.priceLocked ?? (tab.priceKind === 'potential' || itemId === 1627);
  const quantityLocked = listing?.quantityLocked ?? (tab.priceKind === 'potential' || tab.tag.startsWith('BUA_')
    || tab.tag === 'SANTA_HEAD' || [74, 362, 453, 517, 518, 521, 1523, 1524, 1627].includes(itemId)
    || (itemId >= 353 && itemId <= 360) || (itemId >= 372 && itemId <= 378) || [12, 13].includes(type));
  shopListing = {id: listing?.id, tab: Number(tab.id), item: itemId, name: listing?.name ?? found?.name ?? 'Mẫu đã xóa', revision: listing?.revision};
  const form = byId('shop-listing-form');
  const fields = form.elements;
  byId('shop-listing-title').textContent = listing ? 'Sửa dòng bán' : 'Thêm vật phẩm';
  byId('shop-listing-item').textContent = `${shopListing.name} (#${itemId}) · ${tab.name}`;
  byId('shop-cost-field').hidden = priceLocked;
  fields.cost.disabled = priceLocked;
  fields.cost.min = material ? '1' : '0';
  fields.cost.value = listing?.cost ?? (material ? 1 : 0);
  byId('shop-currency-field').hidden = tab.priceKind !== 'money';
  fields.currency.disabled = tab.priceKind !== 'money';
  fields.currency.value = shopCurrencies[listing?.type_sell] ? listing.type_sell : '0';
  byId('shop-material-field').hidden = !material;
  fields.paymentIcon.disabled = !material;
  fields.paymentIcon.value = listing?.icon_spec ?? items.find(({icon_spec}) => Number(icon_spec) > 0)?.icon_spec ?? '';
  fields.quantity.value = listing?.quantity ?? 1;
  fields.quantity.disabled = quantityLocked;
  fields.selling.checked = listing ? Boolean(Number(listing.is_sell)) : true;
  const note = byId('shop-listing-note');
  note.textContent = tab.priceKind === 'potential' ? 'Giá học và thời gian học lấy theo kỹ năng.'
    : tab.priceKind === 'voucher' ? 'Mỗi lượt cần thêm một phiếu giảm giá.'
      : priceLocked ? 'Game tính giá theo số ô hành trang hiện có.'
        : quantityLocked ? 'Vật phẩm này được dùng một lần khi mua.' : '';
  note.hidden = !note.textContent;
  byId('shop-delete-listing').hidden = !listing;
  message('', false, form.querySelector('[data-error]'));
  byId('shop-listing-dialog').showModal();
}

async function saveShopListing(remove = false) {
  const form = byId('shop-listing-form');
  const fields = form.elements;
  if (remove && !confirm(`Xóa dòng bán ${shopListing.name} khỏi tab này?`)) return;
  const body = {...shopListing};
  if (!remove) Object.assign(body, {
    cost: fields.cost.valueAsNumber, currency: Number(fields.currency.value), icon: fields.paymentIcon.valueAsNumber,
    quantity: fields.quantity.valueAsNumber, selling: Number(fields.selling.checked),
  });
  const result = await api('shop/listing' + (remove ? '/delete' : ''), body);
  byId('shop-listing-dialog').close();
  message(result.message);
  await readShopStock(body.tab);
}

async function readBosses() {
  const data = await api('bosses');
  bosses = data.bosses;
  bossSkills = data.skills ?? [];
  spawnMapChoices = data.maps ?? [];
  selectBoss(bosses.find((boss) => boss.id === selectedBoss) ?? null);
  renderBosses();
}

function renderBosses() {
  const search = byId('boss-search').value.trim().toLocaleLowerCase('vi');
  const rows = bosses.filter((boss) => `${boss.id} ${boss.forms.join(' ')}`.toLocaleLowerCase('vi').includes(search))
    .map((boss) => row(detail(boss.name, `#${boss.id} · ${boss.instances} bản`),
      boss.enabled ? (boss.positions.length ? `Đang có ${boss.positions.length}` : 'Đang chờ') : 'Đã tắt',
      button('Sửa', () => selectBoss(boss), boss.id === selectedBoss ? 'primary' : undefined)));
  byId('boss-rows').replaceChildren(...(rows.length ? rows : [emptyRow(3, 'Không tìm thấy boss.')]));
}

function selectBoss(boss) {
  const form = byId('boss-form');
  const previousForm = selectedBoss === boss?.id ? form.elements.combatForm.value : '';
  selectedBoss = boss?.id ?? null;
  form.hidden = !boss;
  byId('boss-placeholder').hidden = Boolean(boss);
  if (!boss) return;
  byId('boss-name').textContent = boss.forms.join(' / ');
  renderBossPosition(boss);
  form.elements.enabled.checked = boss.enabled;
  renderBossSpawn(boss.spawn);
  form.elements.dropMode.value = boss.custom ? 'custom' : 'default';
  byId('boss-drop-summary').textContent = boss.defaultRewardNote || (boss.defaults.length
    ? boss.defaults.map((drop) => `${drop.name} ×${drop.quantity} · ${percent.format(drop.chance / 100)}%`).join(' / ')
    : 'Game dùng bảng rơi có sẵn của boss này.');
  byId('boss-drop-rows').replaceChildren();
  (boss.custom ? boss.drops : boss.defaults).forEach(addBossDrop);
  updateBossDropMode();
  const forms = boss.combatForms ?? [];
  byId('boss-combat').hidden = !forms.length;
  byId('boss-form-picker').hidden = forms.length < 2;
  form.elements.combatForm.replaceChildren(...forms.map(({index, name}) =>
    new Option(`${index + 1}. ${name}`, index)));
  if (forms.some(({index}) => String(index) === previousForm)) form.elements.combatForm.value = previousForm;
  renderBossCombat();
  renderBosses();
}

function currentBossCombatForm() {
  const boss = bosses.find((entry) => entry.id === selectedBoss);
  const index = Number(byId('boss-form').elements.combatForm.value);
  return boss?.combatForms?.find((form) => form.index === index);
}

function renderBossCombat() {
  const values = byId('boss-form').elements;
  const form = currentBossCombatForm();
  if (!form) {
    byId('boss-combat-editor').disabled = true;
    return;
  }
  values.combatMode.value = form.custom ? 'custom' : 'default';
  populateBossCombatMode();
}

function populateBossCombatMode() {
  const values = byId('boss-form').elements;
  const form = currentBossCombatForm();
  const custom = values.combatMode.value === 'custom';
  const setup = custom ? (form.custom ?? form.defaults) : form.defaults;
  values.bossHp.max = form.maxHp;
  for (const [key, name] of Object.entries(bossStatInputs)) values[name].value = setup.stats[key];
  const range = byId('boss-default-hp');
  range.hidden = form.minDefaultHp === form.defaults.stats.hp;
  range.textContent = `HP gốc ngẫu nhiên trong khoảng ${percent.format(form.minDefaultHp)}–${percent.format(form.defaults.stats.hp)}.`;
  byId('boss-skill-rows').replaceChildren();
  setup.skills.forEach(addBossSkill);
  byId('boss-combat-editor').disabled = !custom;
  byId('boss-add-skill').hidden = !custom;
}

function addBossSkill(current) {
  const rows = byId('boss-skill-rows');
  if (rows.childElementCount >= 32) throw new Error('Mỗi dạng boss dùng tối đa 32 kỹ năng.');
  const allowed = currentBossCombatForm().allowedSkills;
  const choices = bossSkills.filter(({id}) => allowed.includes(id));
  const picker = el('select');
  picker.name = 'skillId';
  picker.setAttribute('aria-label', 'Kỹ năng');
  picker.append(...choices.map(({id, name}) => new Option(name, id)));
  const level = el('select');
  level.name = 'skillLevel';
  level.setAttribute('aria-label', 'Cấp kỹ năng');
  const cooldown = el('input');
  Object.assign(cooldown, {type: 'number', name: 'skillCooldown', min: '0', max: '3600000', required: true});
  cooldown.setAttribute('aria-label', 'Hồi chiêu (ms)');
  const chosen = () => choices.find(({id}) => id === Number(picker.value));
  function updateLevels(point = 1) {
    const times = chosen().cooldowns;
    level.replaceChildren(...times.map((_, index) => new Option(index + 1, index + 1)));
    level.value = point;
    cooldown.value = times[point - 1];
  }
  if (current) picker.value = current.id;
  updateLevels(current?.level);
  if (current) cooldown.value = current.cooldown;
  picker.addEventListener('change', () => updateLevels());
  level.addEventListener('change', () => { cooldown.value = chosen().cooldowns[Number(level.value) - 1]; });
  const tr = row(picker, level, cooldown, button('Xóa', () => tr.remove(), 'danger'));
  rows.append(tr);
}

function renderBossPosition(boss) {
  byId('boss-positions').textContent = boss.positions.map(({map, zone}) => `${map} · khu ${zone}`).join(' / ')
    || (boss.enabled ? 'Đang chờ lịch xuất hiện' : 'Đã tắt xuất hiện');
  const action = byId('boss-respawn');
  action.disabled = !boss.enabled || respawningBoss;
  action.title = boss.enabled ? '' : 'Bật và lưu cấu hình xuất hiện trước khi hồi sinh.';
}

function bossMapLabel(id) {
  const map = spawnMapChoices.find((entry) => entry.id === id);
  return map ? `${map.name} (#${id})` : `Map #${id}`;
}

function renderBossSpawn(spawn) {
  byId('boss-spawn').hidden = !spawn;
  if (!spawn) return;
  const follows = byId('boss-spawn-follow');
  follows.hidden = !spawn.follows && spawn.editable;
  follows.textContent = spawn.follows ? `Boss đi theo ${spawn.follows} sẽ xuất hiện cùng map và khu.` : 'Map và khu của boss này do sự kiện quyết định.';
  byId('boss-spawn-mode').hidden = !spawn.editable;
  const form = byId('boss-form');
  selectedSpawnMaps = [...spawn.maps];
  form.elements.spawnMode.value = selectedSpawnMaps.length ? 'custom' : 'default';
  byId('boss-spawn-summary').textContent = spawn.defaults.map(bossMapLabel).join(' · ');
  updateBossSpawnMode();
}

function updateBossSpawnMode() {
  const spawn = bosses.find(({id}) => id === selectedBoss)?.spawn;
  const custom = spawn?.editable && byId('boss-form').elements.spawnMode.value === 'custom';
  byId('boss-spawn-editor').hidden = !custom;
  byId('boss-spawn-summary').hidden = !spawn?.editable || custom;
  if (custom) renderSpawnMaps();
}

function renderSpawnMaps() {
  const picker = byId('boss-form').elements.spawnMap;
  const current = picker.value;
  const choices = spawnMapChoices.filter(({id}) => !selectedSpawnMaps.includes(id));
  picker.replaceChildren(...choices.map(({id, zones}) => new Option(`${bossMapLabel(id)} · ${zones} khu`, id)));
  if (choices.some(({id}) => String(id) === current)) picker.value = current;
  byId('boss-add-map').disabled = !choices.length;
  const selected = selectedSpawnMaps.map((id) => {
    const label = bossMapLabel(id);
    const remove = button('×', () => {
      selectedSpawnMaps = selectedSpawnMaps.filter((mapId) => mapId !== id);
      renderSpawnMaps();
    }, 'subtle');
    remove.setAttribute('aria-label', `Bỏ ${label}`);
    const entry = el('li', label);
    entry.append(remove);
    return entry;
  });
  byId('boss-spawn-maps').replaceChildren(...selected);
}

function updateBossDropMode() {
  const custom = byId('boss-form').elements.dropMode.value === 'custom';
  byId('boss-drop-editor').hidden = !custom;
  byId('boss-drop-summary').hidden = custom;
  byId('boss-drop-editor').querySelectorAll('input').forEach((input) => { input.disabled = !custom; });
}

function addBossDrop(drop) {
  const quantity = el('input');
  Object.assign(quantity, {type: 'number', name: 'quantity', min: '1', max: '32767', value: drop.quantity, required: true});
  quantity.setAttribute('aria-label', `Số lượng ${drop.name}`);
  const chance = el('input');
  Object.assign(chance, {type: 'number', name: 'chance', min: '0', max: '100', step: '0.01', value: drop.chance / 100, required: true});
  chance.setAttribute('aria-label', `Tỷ lệ rơi ${drop.name} (%)`);
  const options = rewardOptionControl(() => drop.itemId, drop.options ?? null, 'Đồ rơi boss');
  const tr = row(withItemIcon(drop.iconId, detail(drop.name, `#${drop.itemId}`)), quantity, chance, options,
    button('Xóa', () => tr.remove(), 'danger'));
  tr.dataset.itemId = drop.itemId; tr.rewardOptions = options;
  byId('boss-drop-rows').append(tr);
}

function openBossItemSearch() {
  if (byId('boss-drop-rows').childElementCount >= 20) throw new Error('Mỗi boss dùng tối đa 20 vật phẩm rơi.');
  const dialog = byId('boss-item-dialog');
  byId('boss-item-search').reset();
  byId('boss-item-rows').replaceChildren();
  message('', false, byId('boss-item-error'));
  dialog.showModal();
}

async function searchBossItems() {
  const {q} = byId('boss-item-search').elements;
  const search = q.value.trim();
  if (!search) return;
  const data = await api(`catalog?q=${encodeURIComponent(search)}`);
  const existing = new Set(Array.from(byId('boss-drop-rows').rows, (tr) => Number(tr.dataset.itemId)));
  const rows = data.items.filter((item) => item.name?.trim() && Number(item.type) !== 22).map((item) => {
    const pick = button('Chọn', () => {
      addBossDrop({itemId: Number(item.id), name: item.name, iconId: item.icon_id, quantity: 1, chance: 10000});
      byId('boss-item-dialog').close();
    });
    // Multiple variants of the same template are separate configured drops.
    return row(withItemIcon(item.icon_id, detail(item.name, `#${item.id}`)), pick);
  });
  if (data.more) rows.push(emptyRow(2, 'Nhập tên cụ thể hơn hoặc tìm theo ID.'));
  byId('boss-item-rows').replaceChildren(...(rows.length ? rows : [emptyRow(2, 'Không tìm thấy vật phẩm.')]));
}

async function saveBoss() {
  const boss = bosses.find((entry) => entry.id === selectedBoss);
  if (!boss) return;
  const values = byId('boss-form').elements;
  const custom = values.dropMode.value === 'custom';
  const drops = custom ? Array.from(byId('boss-drop-rows').rows, (tr) => ({
    itemId: Number(tr.dataset.itemId), quantity: tr.querySelector('[name="quantity"]').valueAsNumber,
    chance: Math.round(tr.querySelector('[name="chance"]').valueAsNumber * 100), options: tr.rewardOptions.rewardOptions,
  })) : [];
  const request = {id: boss.id, enabled: values.enabled.checked, custom, drops, revision: boss.revision};
  if (boss.spawn?.editable) {
    const customSpawn = values.spawnMode.value === 'custom';
    if (customSpawn && !selectedSpawnMaps.length) throw new Error('Hãy thêm ít nhất một map xuất hiện.');
    request.spawnMaps = customSpawn ? selectedSpawnMaps : [];
  }
  const form = currentBossCombatForm();
  if (form) {
    let setup = null;
    if (values.combatMode.value === 'custom') {
      const stats = Object.fromEntries(Object.entries(bossStatInputs).map(([key, name]) => [key, values[name].valueAsNumber]));
      const skills = Array.from(byId('boss-skill-rows').rows, (tr) => ({
        id: Number(tr.querySelector('[name="skillId"]').value),
        level: Number(tr.querySelector('[name="skillLevel"]').value),
        cooldown: tr.querySelector('[name="skillCooldown"]').valueAsNumber,
      }));
      if (!skills.length) throw new Error('Hãy giữ ít nhất một kỹ năng cho dạng boss này.');
      setup = {stats, skills};
    }
    request.combat = {form: form.index, setup};
  }
  const saved = await api('bosses', request);
  bosses = bosses.map((entry) => entry.id === boss.id ? saved.boss : entry);
  if (selectedBoss === boss.id) selectBoss(saved.boss);
  message(`Đã lưu cấu hình ${boss.name}.`);
}

async function respawnBoss() {
  const boss = bosses.find((entry) => entry.id === selectedBoss);
  if (!boss?.enabled || respawningBoss) return;
  respawningBoss = true;
  renderBossPosition(boss);
  try {
    const result = await api('bosses/respawn', {id: boss.id});
    bosses = bosses.map((entry) => entry.id === boss.id ? result.boss : entry);
    renderBosses();
    const count = boss.instances > 1 ? ` ${result.spawned}/${boss.instances} bản` : '';
    message(`Đã hồi sinh${count} ${boss.name}.`);
  } finally {
    respawningBoss = false;
    const current = bosses.find((entry) => entry.id === selectedBoss);
    if (current) renderBossPosition(current);
  }
}

function withItemIcon(id, content) {
  const label = el('div', undefined, 'item-label');
  const icon = el('span', undefined, 'item-icon');
  icon.setAttribute('aria-hidden', 'true');
  if (id !== null && id !== undefined && Number(id) >= 0) {
    const image = el('img');
    image.alt = '';
    image.loading = 'lazy';
    image.addEventListener('error', () => image.remove(), {once: true});
    image.src = '/api/icon?id=' + encodeURIComponent(id);
    icon.append(image);
  }
  label.append(icon, content);
  return label;
}

async function readStatus() {
  const output = byId('status');
  try {
    const status = await api('status');
    state.gameRunning = status.gameRunning;
    output.textContent = 'DB ' + status.database + ' · Game ' + (status.gameRunning ? 'đang chạy' : 'đã dừng');
    output.classList.toggle('warn', status.gameRunning);
  } catch (error) {
    state.gameRunning = true;
    output.textContent = 'Chưa kết nối database';
    output.classList.add('warn');
    throw error;
  } finally {
    updatePlayerMode();
    renderOwned();
  }
}

async function readAccounts() {
  const query = new URLSearchParams(new FormData(byId('account-search')));
  const {accounts} = await api('accounts?' + query);
  const rows = accounts.map((a) => {
    const name = detail(a.username, '#' + a.id + (Number(a.ban) ? ' · Đã khóa' : '') + (Number(a.is_admin) ? ' · Admin' : ''));
    const player = a.player_id ? button(a.name + ' · ' + races[a.gender], () => readPlayer(a.player_id)) : 'Chưa tạo';
    return row(name, player, button('Sửa', () => openAccount(a)));
  });
  byId('account-rows').replaceChildren(...(rows.length ? rows : [emptyRow(3, 'Không có tài khoản phù hợp.')]));
}

function openAccount(account) {
  state.account = account || null;
  const form = byId('account-form');
  form.reset();
  form.elements.username.value = account?.username || '';
  form.elements.username.readOnly = !!account;
  form.elements.username.required = !account;
  form.elements.password.required = !account;
  form.elements.password.placeholder = account ? 'Để trống nếu giữ mật khẩu hiện tại' : '';
  form.elements.ban.checked = !!Number(account?.ban);
  form.elements.active.checked = !!Number(account?.active);
  byId('account-flags').hidden = !account;
  byId('account-title').textContent = account ? 'Sửa tài khoản' : 'Tạo tài khoản test';
  byId('account-context').textContent = account ? `IP gần nhất: ${account.ip_address || 'Chưa có'} · Đăng nhập: ${account.last_time_login || 'Chưa có'}. Khóa tài khoản sẽ đăng xuất phiên game ngay khi server đang chạy.`
    : 'Sau khi tạo, đăng nhập trong client để chọn một trong ba hành tinh.';
  message('', false, form.querySelector('[data-error]'));
  byId('account-dialog').showModal();
}

async function readPlayer(id) {
  const player = await api('player?id=' + id);
  state.player = player;
  byId('character-empty').hidden = true;
  byId('character-detail').hidden = false;
  byId('character-name').textContent = player.name + ' · #' + player.id;
  byId('character-race').textContent = races[player.gender] || 'Khác';
  const form = byId('stats-form');
  for (const [key, value] of Object.entries(player.stats)) form.elements[key].value = value;
  form.elements.refill.checked = false;
  updatePlayerMode();
  renderOwned();
  renderGrantHistory(player.grants || []);
}

function updatePlayerMode() {
  const live = state.player?.live && state.gameRunning;
  byId('save-stats').disabled = state.gameRunning && !live;
  byId('delete-player').disabled = !state.player || state.gameRunning;
  byId('give-item').disabled = !state.player;
  byId('delete-player-note').hidden = !state.player || !state.gameRunning;
  byId('character-mode').textContent = live
    ? 'Nhân vật đang online. Chỉ số được lưu và gửi thẳng vào game.'
    : state.gameRunning
      ? 'Đang xem bản lưu. Để chỉnh trực tiếp, chạy game bằng SRC_NRO/run-power-v2.bat, đăng nhập nhân vật rồi bấm Làm mới.'
      : 'Đang đọc bản lưu. Game áp dụng dữ liệu mới ở lần đăng nhập tiếp theo.';
}

async function deletePlayer() {
  if (!state.player || state.gameRunning) return;
  const {id, accountId, name} = state.player;
  if (!confirm('Xóa vĩnh viễn nhân vật ' + name + ' (#' + id + ') của tài khoản #' + accountId
    + '? Tiến độ, vật phẩm và đệ tử sẽ mất. Tài khoản và mật khẩu được giữ lại.')) return;

  byId('delete-player').disabled = true;
  try {
    const result = await api('player/delete', {id, accountId, name});
    if (state.player?.id === id) {
      state.player = null;
      byId('character-detail').hidden = true;
      byId('character-empty').hidden = false;
      byId('account-search').elements.q.value = String(accountId);
    }
    message(result.message);
    await readAccounts();
  } finally {
    updatePlayerMode();
  }
}

function renderOwned() {
  if (!state.player) return;
  byId('inventory-source').textContent = state.player.itemsLive
    ? 'Kho đang đọc trực tiếp từ game. Bấm Làm mới sau khi đổi đồ.'
    : 'Đang xem kho theo bản lưu database.';
  const bag = byId('bag').value;
  const rows = state.player.items.filter((item) => item.bag === bag).map((item) => {
    const isCostume = Number(item.type) === 5;
    const label = withItemIcon(item.icon_id, detail(item.name, '#' + item.id + (isCostume ? ' · Cải trang' : '') + ' · ' + item.options.length + ' option'));
    return row(item.slot + 1, label, item.quantity, button(state.gameRunning || state.player.itemsLive ? 'Xem' : 'Sửa', () => openOptions(item, 'owned')));
  });
  byId('owned-rows').replaceChildren(...(rows.length ? rows : [emptyRow(4, 'Kho này chưa có vật phẩm.')]));
}

async function readCatalog(page = 1) {
  const query = new URLSearchParams(new FormData(byId('catalog-search')));
  query.set('page', String(page));
  const data = await api('catalog?' + query);
  state.page = data.page;
  const rows = data.items.map((item) => row(item.id, withItemIcon(item.icon_id, el('span', item.name)), Number(item.type) === 5 ? '5 · Cải trang' : item.type,
    button('Xem', () => readItem(item.id))));
  byId('catalog-rows').replaceChildren(...(rows.length ? rows : [emptyRow(4, 'Không có mẫu phù hợp.')]));
  byId('prev').disabled = page === 1;
  byId('next').disabled = !data.more;
  byId('page-number').textContent = 'Trang ' + page;
}

async function readItem(id) {
  const {template, shops} = await api('item?id=' + id);
  state.item = template;
  const meta = el('dl', undefined, 'meta');
  for (const [label, value] of [
    ['Mã mẫu', '#' + template.id], ['Type', template.type], ['Hành tinh', races[template.gender] ?? 'Mọi hành tinh'],
    ['Icon', template.icon_id], ['Part', template.part], ['SM yêu cầu', template.power_require],
  ]) {
    const block = el('div');
    block.append(el('dt', label), el('dd', value));
    meta.append(block);
  }
  const optionsHeader = el('div', undefined, 'section-head');
  optionsHeader.append(el('h3', 'Chỉ số mặc định'), button('Chỉnh chỉ số', () => openOptions(template, 'template')));
  const body = [withItemIcon(template.icon_id, el('h2', template.name)), el('p', template.description || '', 'muted'), meta,
    optionsHeader, el('p', template.options.length + ' dòng · Áp dụng cho món nhận mới. Dòng shop có thể đặt chỉ số riêng.', 'muted'),
    el('h3', 'Các dòng bán ở shop')];
  if (!shops.length) {
    body.push(el('p', 'Chưa có dòng bán.', 'muted'));
  } else {
    body.push(el('p', 'Nếu game có cầu nối, mở lại shop để thấy option mới. Món đã mua giữ option riêng.', 'muted'));
    const table = el('table');
    for (const shop of shops) {
      table.append(row(detail(shop.tab || ('Tab #' + shop.tab_id), 'Dòng #' + shop.id + (Number(shop.is_sell) ? '' : ' · Đã ẩn')),
        shop.cost, button('Chỉnh option', () => openOptions(shop, 'shop'))));
    }
    body.push(table);
  }
  byId('template').replaceChildren(...body);
  byId('template').append(button('Chỉnh tất cả thuộc tính / part / icon', () => openRecordByKey('item_template', {id: String(template.id)})));
}

// Local edits belong to this exact reward row; the parent form commits them.
function rewardOptionControl(templateId, initial, context, limit = 100, defaults = {}) {
  const cell = el('div', undefined, 'reward-options');
  cell.rewardOptions = initial == null ? null : initial.map(pair => pair.map(Number));
  const summary = el('small', '', 'muted');
  const paint = () => { summary.textContent = cell.rewardOptions === null ? (defaults.label || 'Mặc định theo vật phẩm') : `Riêng ${cell.rewardOptions.length} dòng`; };
  cell.append(button('Chỉnh option', async () => {
    const id = Number(templateId());
    if (!Number.isInteger(id) || id < 0) throw new Error('Hãy chọn vật phẩm trước khi chỉnh option.');
    const data = await api('item?id=' + id);
    const template = data.template;
    const options = cell.rewardOptions === null ? (defaults.options?.(id) ?? template.options ?? []) : cell.rewardOptions;
    await openOptions({id, name: template.name, options: options.map(p => [...p]), limit,
      context: `${context} · #${id} ${template.name}. Chỉ áp dụng dòng này; lưu biểu mẫu chính để hoàn tất.`,
      save: pairs => { cell.rewardOptions = pairs; paint(); }}, 'reward');
  }), button('Dùng mặc định', () => { cell.rewardOptions = null; paint(); }, 'subtle'), summary);
  paint(); return cell;
}

async function openOptions(item, kind) {
  optionCatalog ??= await api('options');
  const readOnly = kind === 'owned' && (state.gameRunning || state.player.itemsLive);
  state.target = {kind, item, playerId: state.player?.id, templateId: state.item?.id};
  const context = {
    owned: () => item.name + ' · ' + bagNames[item.bag] + ' · Ô ' + (item.slot + 1),
    shop: () => state.item.name + ' · Dòng shop #' + item.id,
    template: () => item.name + ' · Chỉ số mặc định của mẫu #' + item.id,
    reward: () => item.context,
  };
  byId('option-context').textContent = context[kind]();
  const flags = Object.entries(optionCatalog.effects).filter(([id]) => optionCatalog.options.some((option) => option.id == id));
  byId('effect-options').replaceChildren(...flags.map(([id, name]) => {
    const label = el('label', undefined, 'check');
    const input = el('input');
    input.type = 'checkbox';
    input.dataset.option = id;
    input.checked = item.options.some(([option]) => option === Number(id));
    input.disabled = readOnly;
    label.append(input, name);
    return label;
  }));
  byId('option-rows').replaceChildren();
  for (const [index, [id, param]] of item.options.entries()) {
    if (!flags.some(([flagId]) => Number(flagId) === id)) addOption(id, param, readOnly, index);
  }
  byId('new-option').disabled = readOnly;
  byId('save-options').disabled = readOnly;
  byId('remove-item').hidden = readOnly || kind !== 'owned' || item.type === null;
  byId('owned-quantity-label').hidden = kind !== 'owned';
  byId('owned-quantity').value = item.quantity ?? 1;
  byId('owned-quantity').disabled = readOnly || kind !== 'owned';
  message('', false, byId('option-form').querySelector('[data-error]'));
  byId('option-dialog').showModal();
}

function addOption(id = '', param = '', readOnly = false, index) {
  const line = el('div', undefined, 'option-line');
  if (index !== undefined) line.dataset.index = String(index);
  const choice = el('select');
  choice.required = true;
  choice.disabled = readOnly;
  choice.setAttribute('aria-label', 'Chỉ số');
  choice.append(new Option('Chọn option', ''));
  for (const [optionId, label] of quickOptions) {
    if (optionCatalog.options.some((o) => Number(o.id) === optionId)) choice.append(new Option(label + ' · #' + optionId, String(optionId)));
  }
  for (const option of optionCatalog.options) {
    if (!quickOptions.has(Number(option.id)) && !(option.id in optionCatalog.effects)) {
      choice.append(new Option('#' + option.id + ' · ' + option.name, String(option.id)));
    }
  }
  if (id !== '' && !Array.from(choice.options).some((entry) => entry.value === String(id))) {
    choice.append(new Option('Option cũ #' + id, String(id)));
  }
  choice.value = String(id);
  const value = el('input');
  value.inputMode = 'numeric';
  value.value = param;
  value.disabled = readOnly;
  value.required = true;
  value.setAttribute('aria-label', 'Giá trị');
  value.placeholder = 'Giá trị';
  const remove = button('×', () => line.remove(), 'subtle');
  remove.setAttribute('aria-label', 'Bỏ dòng');
  remove.disabled = readOnly;
  line.append(choice, value, remove);
  byId('option-rows').append(line);
}

async function saveOptions(remove = false) {
  const {kind, item, playerId, templateId} = state.target;
  const chosenEffects = new Set(Array.from(byId('effect-options').querySelectorAll('input:checked'), (input) => Number(input.dataset.option)));
  const rows = Array.from(byId('option-rows').children, (line, index) => ({
    index: Number(line.dataset.index ?? item.options.length + index),
    option: [line.children[0].value, line.children[1].value.trim()],
  }));
  item.options.forEach((option, index) => {
    if (chosenEffects.has(option[0])) rows.push({index, option});
  });
  const options = rows.sort((a, b) => a.index - b.index).map((entry) => entry.option);
  for (const id of chosenEffects) {
    if (!item.options.some(([option]) => option === id)) options.push([id, 0]);
  }
  if (kind === 'reward') {
    const pairs = options.map(([id, param]) => [Number(id), Number(param)]);
    if (pairs.length > item.limit || new Set(pairs.map(p => p[0])).size !== pairs.length || pairs.some(([id,param]) => !Number.isInteger(id) || !Number.isInteger(param) || id < 0 || id > 254 || param < 0 || param > 32767))
      throw new Error(`Option không trùng mã, tối đa ${item.limit} dòng; giá trị từ 0 đến 32.767.`);
    item.save(pairs); byId('option-dialog').close(); return;
  }
  const body = {id: item.id, revision: item.revision, options};
  if (kind === 'owned') Object.assign(body, {id: playerId, bag: item.bag, slot: item.slot, quantity: byId('owned-quantity').value});
  const path = kind === 'owned' ? 'player/item' + (remove ? '/remove' : '') : {
    shop: 'shop/options',
    template: 'item/options',
  }[kind];
  const data = await api(path, body);
  byId('option-dialog').close();
  message(data.message);
  if (kind === 'owned') await readPlayer(playerId);
  else await readItem(templateId);
}

function bindForm(id, action) {
  const form = byId(id);
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    const submit = event.submitter;
    const output = form.querySelector('[data-error]') || byId('notice');
    message('', false, output);
    if (submit) submit.disabled = true;
    run(action, output).finally(() => {
      if (id === 'stats-form') updatePlayerMode();
      else if (submit) submit.disabled = false;
    });
  });
}

document.querySelectorAll('[data-view]').forEach((tab) => tab.addEventListener('click', () => run(async () => {
  state.view = tab.dataset.view;
  document.querySelectorAll('[data-view]').forEach((node) => {
    node.classList.toggle('selected', node === tab);
    node.setAttribute('aria-pressed', String(node === tab));
    byId(node.dataset.view).hidden = node !== tab;
  });
  message('');
  if (['wallets','trades'].includes(state.view)) await readWalletTradeRecords(state.view);
  if (state.view === 'catalog') await readCatalog(state.page);
  if (state.view === 'accounts') await readAccounts();
  if (state.view === 'bosses') await readBosses();
  if (state.view === 'shops') await readShops();
  if (state.view === 'lucky') await readLucky();
  if (state.view === 'dragon') await readDragonWheel();
  if (state.view === 'quest-rewards') await readQuestRewards();
  if (['dashboard', 'database', 'history'].includes(state.view)) await readWorkbenchView();
  if (['mobs', 'control', 'security', 'giftcodes'].includes(state.view)) await readOperationsView();
})));
document.querySelectorAll('[data-close]').forEach((node) => node.addEventListener('click', () => node.closest('dialog').close()));
byId('refresh').addEventListener('click', () => run(async () => {
  await readStatus();
  if (['dashboard', 'database', 'history'].includes(state.view)) {
    await readWorkbenchView();
  } else if (state.view === 'accounts') {
    await readAccounts();
    if (state.player) await readPlayer(state.player.id);
  } else if (['wallets','trades'].includes(state.view)) {
    await readWalletTradeRecords(state.view);
  } else if (state.view === 'quest-rewards') {
    await readQuestRewards(true);
  } else if (state.view === 'catalog') {
    await readCatalog(state.page);
    if (state.item) await readItem(state.item.id);
  } else if (state.view === 'dragon') {
    await readDragonWheel();
  } else if (state.view === 'lucky') {
    await readLucky();
  } else if (state.view === 'shops') {
    await readShops();
  } else if (['mobs', 'control', 'security', 'giftcodes'].includes(state.view)) {
    await readOperationsView();
  } else {
    await readBosses();
  }
}));
byId('shop-search').addEventListener('input', renderShops);
byId('shop-tab').addEventListener('change', () => run(() => readShopStock(Number(byId('shop-tab').value))));
byId('shop-add-listing').addEventListener('click', findShopListingItem);
byId('shop-delete-listing').addEventListener('click', () => run(() => saveShopListing(true), byId('shop-listing-form').querySelector('[data-error]')));
bindForm('shop-item-search', searchShopListingItem);
bindForm('shop-listing-form', () => saveShopListing());
byId('logout').addEventListener('click', () => run(async () => { await api('logout', {}); location.reload(); }));
byId('new-account').addEventListener('click', () => openAccount());
byId('delete-player').addEventListener('click', () => run(deletePlayer));
byId('prev').addEventListener('click', () => run(() => readCatalog(state.page - 1)));
byId('next').addEventListener('click', () => run(() => readCatalog(state.page + 1)));
byId('bag').addEventListener('change', renderOwned);
byId('new-option').addEventListener('click', () => addOption());
byId('remove-item').addEventListener('click', () => {
  if (confirm('Xóa toàn bộ số lượng trong ô này?')) {
    run(() => saveOptions(true), byId('option-form').querySelector('[data-error]'));
  }
});
byId('fill-resources').addEventListener('click', () => {
  for (const key of ['gold', 'gem', 'ruby']) {
    const input = byId('stats-form').elements[key];
    input.value = input.dataset.max;
  }
});
bindForm('account-search', readAccounts);
bindForm('catalog-search', () => readCatalog());
bindForm('boss-form', saveBoss);
bindForm('boss-item-search', searchBossItems);
byId('boss-search').addEventListener('input', renderBosses);
byId('boss-form').elements.dropMode.addEventListener('change', updateBossDropMode);
byId('boss-form').elements.spawnMode.addEventListener('change', updateBossSpawnMode);
byId('boss-add-map').addEventListener('click', () => {
  const value = byId('boss-form').elements.spawnMap.value;
  if (!value) return;
  selectedSpawnMaps.push(Number(value));
  renderSpawnMaps();
});
byId('boss-form').elements.combatForm.addEventListener('change', renderBossCombat);
byId('boss-form').elements.combatMode.addEventListener('change', populateBossCombatMode);
byId('boss-add-skill').addEventListener('click', () => run(() => addBossSkill()));
byId('boss-add-drop').addEventListener('click', () => run(openBossItemSearch));
byId('boss-respawn').addEventListener('click', () => run(respawnBoss));
bindForm('account-form', async () => {
  const values = byId('account-form').elements;
  const body = {username: values.username.value, password: values.password.value};
  if (state.account) Object.assign(body, {id: state.account.id, active: Number(values.active.checked), ban: Number(values.ban.checked)});
  const result = state.account ? await submitAccountEdit(body, async () => message('Server đang lưu và ngắt phiên tài khoản. Đang kiểm tra biên nhận…', false, byId('account-form').querySelector('[data-error]')))
    : await api('accounts/create', body);
  if (result.commandState && result.commandState !== 'completed') { message(result.message, false, byId('account-form').querySelector('[data-error]')); return; }
  byId('account-dialog').close();
  if (!state.account) byId('account-search').elements.q.value = body.username;
  message(result.message);
  try { await readAccounts(); } catch { message('Đã lưu tài khoản. Bấm Làm mới để tải lại danh sách.'); }
});
bindForm('stats-form', async () => {
  const form = byId('stats-form');
  const stats = {};
  for (const [key, before] of Object.entries(state.player.stats)) {
    if (form.elements[key].value !== before) stats[key] = form.elements[key].value;
  }
  const refill = form.elements.refill.checked;
  if (!Object.keys(stats).length && !refill) throw new Error('Chưa có chỉ số nào thay đổi.');
  const {id, revision, live} = state.player;
  const result = await api('player/stats', {id, revision, stats, refill, live});
  message(result.message);
  await readPlayer(id);
});
bindForm('option-form', () => saveOptions());
document.addEventListener('DOMContentLoaded', () => run(async () => { await readStatus(); await readDashboard(); }));

// Lucky rounds use integer 1/10000-percent units throughout the API.
let luckyData, luckyCurrent;
const luckyPercent = new Intl.NumberFormat('vi-VN', {maximumFractionDigits:4});
// Keep integer units aligned with LuckyRoundRules, including the fixed share of #20.
const luckyFixed = [[2227,231500],[16,2000],[17,5000],[18,80000],[19,126520],[381,56113],[384,56113],[382,56112],[383,56112],[2006,90750],[1150,5000],[1153,5000],[1152,5000],[1151,5000],[20,9780]];
async function readLucky() { luckyData=await api('lucky-round'); paintLucky(); }
function luckyInput(value,min,max,step='1') {const n=el('input');n.type='number';n.value=String(value??'');n.min=min;n.max=max;n.step=step;n.required=true;return n;}
function luckyItemCell(value, items = luckyData?.items) {
  const cell=el('div');const n=luckyInput(value,0,32767);n.dataset.field='item';cell.append(n);
  const label=el('small',items?.find(i=>Number(i.id)===Number(value))?.name||'Tra ID tại Item & cải trang','muted');cell.append(label);
  n.addEventListener('change',()=>run(async()=>{if(n.value!==''){const result=await api('item?id='+encodeURIComponent(n.value));label.textContent=result.template.name;}}));return cell;
}
function addLuckyVip(entry={}) {
 const qty=luckyInput(entry.quantity??1,1,99999);qty.dataset.field='quantity';
 const rate=luckyInput(entry.rate===undefined?'':entry.rate/10000,.0001,21,'.0001');rate.dataset.field='rate';rate.addEventListener('input',luckyRate);
 const pity=el('input');pity.type='checkbox';pity.checked=entry.pity===true;pity.dataset.field='pity';
 const initial=entry.customOptions || entry.options?.length ? (entry.options || []) : null;
 const options=rewardOptionControl(()=>tr.querySelector('[data-field="item"]').value,initial,'Phần thưởng vòng quay');options.dataset.field='options';
 const tr=row(luckyItemCell(entry.item),qty,rate,pity,options,button('Xóa',()=>{tr.remove();luckyRate();},'danger'));
 byId('lucky-vip').append(tr);luckyRate();
}
function addLuckyExchange(entry={}) {
 const type=el('select');for(const [id,name] of [[821,'Vé thường'],[820,'Vé cao cấp']]){const o=el('option',name);o.value=id;type.append(o);}type.value=entry.ticket??821;type.dataset.field='ticket';
 const quantity=luckyInput(entry.quantity??400,1,99999);quantity.dataset.field='quantity';
 const required=rewardOptionControl(()=>tr.querySelector('[data-field="item"]').value,entry.requiredOptions,'Điều kiện trên vật phẩm đem đổi',100,{label:'Chỉ xét ID',options:()=>[]});
 const options=rewardOptionControl(()=>type.value,entry.options,'Vé nhận sau khi đổi');
 required.dataset.field='requiredOptions';options.dataset.field='options';
 const tr=row(luckyItemCell(entry.item),required,type,quantity,options,button('Xóa',()=>tr.remove(),'danger'));byId('lucky-exchange').append(tr);
}
function addLuckyShop(entry={}) {
 const qty=luckyInput(entry.quantity??1,1,32767);qty.dataset.field='quantity';
 const money=el('select'); for(const [id,name] of [[0,'Vàng'],[1,'Ngọc xanh'],[3,'Hồng Ngọc'],[4,'Coupon'],[5,'Thỏi Vàng']]) money.append(new Option(name,id)); money.value=entry.currency??3;money.dataset.field='currency';
 const price=luckyInput(entry.price??0,0,2147483647);price.dataset.field='price';
 const options=rewardOptionControl(()=>tr.querySelector('[data-field="item"]').value,entry.options??null,'Shop vé Thượng Đế');options.dataset.field='options';
 const tr=row(luckyItemCell(entry.item),qty,money,price,options,button('Xóa',()=>tr.remove(),'danger'));
 byId('lucky-shop').append(tr);
}
function luckyRate() {
 const total=[...byId('lucky-vip').querySelectorAll('[data-field="rate"]')].reduce((sum,n)=>sum+Math.round((Number(n.value)||0)*10000),0);
 const seven=luckyPercent.format((9780+210000-total)/10000)+'%';
 byId('lucky-rate').textContent='VIP: '+luckyPercent.format(total/10000)+'% / 21% · Ngọc Rồng 7 sao (cả phần cố định): '+seven;
 byId('lucky-rate').classList.toggle('error',total>210000);
 byId('lucky-base').querySelector('[data-seven]').textContent=seven;
 byId('lucky-form').querySelector('button.primary').disabled=total>210000;
}
function paintLucky() {
 luckyCurrent=luckyData.wheels.find(w=>w.wheel===Number(byId('lucky-wheel').value));if(!luckyCurrent)throw new Error('Hãy chạy run.bat để khởi tạo hai vòng quay.');
 byId('vip-reset-card').hidden=luckyCurrent.wheel!==1;
 const form=byId('lucky-form'),cfg=luckyCurrent.config;for(const key of ['enabled','shopEnabled'])form.elements.namedItem(key).checked=cfg[key];
 for(const key of ['pity','ticketCurrency','ticketPrice'])form.elements.namedItem(key).value=cfg[key];
 byId('lucky-base').replaceChildren();
 for(const [id,rate] of luckyFixed){
  const name=id===2227?'Gói vàng ngẫu nhiên 1–100 triệu':luckyData.items.find(i=>Number(i.id)===id)?.name;
  const options=rewardOptionControl(()=>id,cfg.baseOptions?.find(e=>e.item===id)?.options,'Quà cơ bản Thượng Đế');
  const tr=row('#'+id+' · '+(name||'Chưa có tên'),luckyPercent.format(rate/10000)+'%',options);
  tr.dataset.item=id;
  if(id===20)tr.children[1].dataset.seven='true';
  byId('lucky-base').append(tr);
 }
 byId('lucky-vip').replaceChildren();byId('lucky-exchange').replaceChildren();cfg.vip.forEach(addLuckyVip);cfg.exchange.forEach(addLuckyExchange);
 byId('lucky-shop').replaceChildren();
 const offers=cfg.shop??[{item:luckyCurrent.wheel===0?821:820,quantity:1,currency:cfg.ticketCurrency,price:cfg.ticketPrice,options:null}];
 offers.forEach(addLuckyShop);luckyRate();
}
byId('lucky-wheel').addEventListener('change',()=>run(async()=>paintLucky()));
// Separate from the settings form. Enter cannot submit the destructive action.
{
  const el = name => byId('vip-reset-' + name);
  const dialog = el('dialog'), phrase = el('phrase'), output = el('result');
  let token = '', busy = false;
  function buttons() {
    el('open').disabled = el('next').disabled = el('cancel').disabled = busy;
    el('apply').disabled = busy || phrase.value !== 'RESET VIP';
  }
  function clearReset() {
    token = '';
    phrase.value = '';
    dialog.close();
  }
  dialog.addEventListener('cancel', event => {
    event.preventDefault();
    if (!busy) clearReset();
  });
  el('cancel').onclick = clearReset;
  phrase.oninput = buttons;
  async function resetStep(step) {
    if (busy || byId('lucky-wheel').value !== '1' || luckyCurrent?.wheel !== 1) return;
    if (step !== 'preview' && (!dialog.open || !token)) return;
    busy = true;
    buttons();
    message('', false, output);
    try {
      const result = await api('lucky-round/reset-vip', {step, wheel:1, token,
        phrase:step === 'apply' ? phrase.value : undefined});
      if (step === 'apply') {
        clearReset();
        message('Đã đưa điểm bảo hiểm cao cấp của ' + result.count.toLocaleString('vi-VN') +
          ' nhân vật về 0. Mã đợt ' + result.auditId + '. ' + (result.auditWarning || ''), false, output);
        return;
      }
      if (byId('lucky-wheel').value !== '1' || state.view !== 'lucky') return clearReset();
      if (result.count === 0) return message('Tất cả nhân vật đã có 0 điểm bảo hiểm cao cấp.', false, output);
      token = result.token;
      const first = step === 'preview';
      el('title').textContent = first ? 'Xác nhận lần 1/2' : 'Xác nhận lần 2/2';
      el('next').hidden = !first;
      el('label').hidden = el('apply').hidden = first;
      phrase.value = '';
      if (first) {
        el('count').textContent = result.count.toLocaleString('vi-VN') + ' nhân vật';
        dialog.showModal();
      } else phrase.focus();
    } catch (error) {
      clearReset();
      message(step === 'apply' && error.uncertain
        ? 'Chưa rõ kết quả. Kiểm tra lịch sử vòng quay trước khi thao tác lại.' : error.message, true, output);
    } finally {
      busy = false;
      buttons();
    }
  }
  el('open').onclick = () => resetStep('preview');
  el('next').onclick = () => resetStep('confirm');
  el('apply').onclick = () => resetStep('apply');
}

byId('lucky-add-vip').addEventListener('click',()=>addLuckyVip());
byId('lucky-add-shop').addEventListener('click',()=>{if(byId('lucky-shop').children.length>=50)throw new Error('Tối đa 50 dòng mỗi vòng.');addLuckyShop();});
byId('lucky-add-exchange').addEventListener('click',()=>addLuckyExchange());
byId('lucky-form').addEventListener('submit',event=>{event.preventDefault();run(async()=>{
 const form=event.currentTarget,field=k=>form.elements.namedItem(k);const config={enabled:field('enabled').checked,shopEnabled:field('shopEnabled').checked,pity:Number(field('pity').value),ticketCurrency:Number(field('ticketCurrency').value),ticketPrice:Number(field('ticketPrice').value),vip:[],exchange:[]};
 for(const tr of byId('lucky-vip').children){const get=k=>tr.querySelector('[data-field="'+k+'"]');const options=get('options').rewardOptions;
  config.vip.push({item:Number(get('item').value),quantity:Number(get('quantity').value),rate:Math.round(Number(get('rate').value)*10000),pity:get('pity').checked,options:options??[],customOptions:options!==null});}
 config.baseOptions=[];
 for(const tr of byId('lucky-base').children){
  const options=tr.querySelector('.reward-options').rewardOptions;
  if(options!==null)config.baseOptions.push({item:Number(tr.dataset.item),options});
 }
 config.shop=[...byId('lucky-shop').children].map(tr=>{const get=k=>tr.querySelector('[data-field="'+k+'"]');return {item:Number(get('item').value),quantity:Number(get('quantity').value),currency:Number(get('currency').value),price:Number(get('price').value),options:get('options').rewardOptions};});
 if(config.shopEnabled && config.shop.some(row=>row.price<1))throw new Error('Hãy đặt giá lớn hơn 0 cho từng món trước khi mở Shop vé.');
 for(const tr of byId('lucky-exchange').children){const get=k=>tr.querySelector('[data-field="'+k+'"]');config.exchange.push({item:Number(get('item').value),ticket:Number(get('ticket').value),quantity:Number(get('quantity').value),requiredOptions:get('requiredOptions').rewardOptions,options:get('options').rewardOptions});}
 luckyData=await api('lucky-round',{wheel:luckyCurrent.wheel,revision:luckyCurrent.revision,config});paintLucky();message('Đã lưu. Tổng tỷ lệ luôn 100%. Người chơi mở lại vòng quay để nhận cấu hình mới.');
});});
