'use strict';

const questEditor = (() => {
  const groups = {main: 'Nhiệm vụ chính', daily: 'Truy nã ngày', chest: 'Rương truy nã', milestone: 'Quà theo mốc'};
  const resources = {'-1': 'Vàng', '-2': 'Ngọc xanh', '-3': 'Hồng Ngọc', '-4': 'Coupon'};
  const node = id => document.getElementById(id);
  const form = node('quest-form');
  let rows = [], selected = null, dirty = false, busy = false, loaded = false;
  let picking = null, pickerPage = 1, pickerQuery = '', searchSequence = 0;
  const status = (text, error = false) => message(text, error, node('quest-feedback'));
  const identify = row => row.kind + ':' + row.target;
  function renderList() {
    const kind = node('quest-kind').value, query = node('quest-search').value.trim().toLocaleLowerCase('vi');
    const filtered = rows.filter(row => (!kind || row.kind === kind) && (row.label + ' ' + row.target).toLocaleLowerCase('vi').includes(query));
    node('quest-count').textContent = `${filtered.length} / ${rows.length} dòng thưởng`;
    node('quest-list').replaceChildren(...filtered.map(row => {
      const tr = el('tr');
      const title = el('td'); title.append(el('strong', row.label), el('small', groups[row.kind], 'muted'));
      const summary = row.rewards.map(gift => `${Number(gift.quantity).toLocaleString('vi-VN')} × ${gift.name || resources[gift.id] || '#' + gift.id}`).join('; ');
      const action = el('td');const choose = button(selected && identify(selected) === identify(row) ? 'Đang chọn' : 'Chỉnh', () => select(row));
      choose.disabled = busy;action.append(choose);tr.append(title, el('td', summary), action);return tr;
    }));
  }
  function select(row, force = false) {
    if(busy) return;
    if(!force && dirty && !window.confirm('Bỏ bản chỉnh chưa lưu để mở mốc khác?')) return;
    selected = structuredClone(row);dirty = false;form.hidden = false;node('quest-empty').hidden = true;
    node('quest-title').textContent = row.label;
    node('quest-detail').textContent = `${groups[row.kind]} · Bản cấu hình ${row.revision}. Mỗi mốc có cấu hình riêng.`;
    status('');renderBundle();renderList();
  }
  function changed() {dirty = true;status('Có thay đổi chưa lưu.');}
  function label(text, input) {const result = el('label', text);result.append(input);return result;}
  function numeric(value, min, max) {
    const input = el('input');input.type = 'number';input.step = '1';input.min = String(min);input.max = String(max);input.value = value;input.required = true;return input;
  }
  function renderBundle() {
    node('quest-bundle').replaceChildren(...selected.rewards.map((gift, index) => {
      const card = el('div', undefined, 'card stack'), fields = el('div', undefined, 'fields');
      const id = numeric(gift.id, -4, 32767), quantity = numeric(gift.quantity, 1, 1000000000);
      const name = el('p', gift.name || resources[gift.id] || 'Vật phẩm #' + gift.id, 'muted');
      id.addEventListener('input', () => {gift.id = Number(id.value);delete gift.name;if(gift.id < 0) {gift.options = null;mode.value = 'default';options.value = '';options.disabled = true;mode.disabled = true;} else mode.disabled = false;
        name.textContent = resources[gift.id] || 'Vật phẩm #' + gift.id;changed();});
      quantity.addEventListener('input', () => {gift.quantity = Number(quantity.value);changed();});
      fields.append(label('ID vật phẩm / tài nguyên', id), label('Số lượng', quantity));
      const mode = el('select');for(const [value, text] of [['default','Option mặc định'],['none','Không option'],['custom','Option riêng']]) {const choice = el('option', text);choice.value = value;mode.append(choice);}
      mode.value = gift.options == null ? 'default' : gift.options.length ? 'custom' : 'none';mode.disabled = gift.id < 0;
      const options = el('input');options.type = 'text';options.placeholder = '30:1;50:20';options.maxLength = 1600;
      options.value = gift.options?.map(pair => pair.join(':')).join(';') || '';options.disabled = mode.value !== 'custom' || gift.id < 0;
      mode.addEventListener('change', () => {options.disabled = mode.value !== 'custom';changed();});options.addEventListener('input', changed);
      card.dataset.index = String(index);card.append(name, fields, label('Chỉ số vật phẩm', mode), label('Option riêng · mã:giá trị', options));
      card._questInputs = {id, quantity, mode, options};
      const actions = el('div', undefined, 'form-actions');actions.append(button('Tìm vật phẩm', async () => {picking = {gift, id, name, mode, options};pickerPage = 1;pickerQuery = '';node('quest-picker-search').elements.q.value = '';node('quest-picker').showModal();await searchItems();}),
        button('Xóa quà', () => {capture();selected.rewards.splice(index, 1);changed();renderBundle();}));card.append(actions);return card;
    }));
  }
  function capture() {
    return [...node('quest-bundle').children].map((card, index) => {
      const {id, quantity, mode, options} = card._questInputs;
      let pairs = null;
      if(Number(id.value) >= 0 && mode.value === 'custom') {
        if(!options.value.trim()) throw new Error('Nhập option riêng hoặc chọn “Không option”.');
        const seen = new Set();pairs = options.value.trim().split(';').map(text => {
          if(!/^\s*\d+\s*:\s*\d+\s*$/.test(text))throw new Error('Option cần dạng 30:1;50:20.');
          const pair = text.split(':').map(Number);
          if(pair[0] > 254 || pair[1] > 32767 || seen.has(pair[0]))throw new Error('Option trùng mã hoặc vượt giới hạn (mã 0–254, giá trị 0–32.767).');
          seen.add(pair[0]);return pair;
        });
      } else if(Number(id.value) >= 0 && mode.value === 'none') pairs = [];
      if(!id.checkValidity() || !quantity.checkValidity())throw new Error('Kiểm tra ID và số lượng quà.');
      const gift = {id: Number(id.value), quantity: Number(quantity.value), options: pairs};
      selected.rewards[index] = {...gift, name: selected.rewards[index].name};return gift;
    });
  }
  async function searchItems() {
    const sequence = ++searchSequence;node('quest-picker-note').textContent = 'Đang tìm…';
    const data = await api('catalog?q=' + encodeURIComponent(pickerQuery) + '&page=' + pickerPage);
    if(sequence !== searchSequence) return;
    node('quest-picker-rows').replaceChildren(...data.items.map(item => {
      const tr = el('tr'), action = el('td');action.append(button('Chọn', () => {
        if(!picking)return;picking.gift.id = Number(item.id);picking.gift.name = item.name;picking.id.value = item.id;
        picking.name.textContent = item.name;picking.mode.disabled = false;node('quest-picker').close();changed();
      }));tr.append(el('td', item.id), el('td', item.name), action);return tr;
    }));node('quest-picker-note').textContent = `Trang ${pickerPage} · ${data.items.length} vật phẩm`;
    node('quest-picker-prev').disabled = pickerPage <= 1;node('quest-picker-next').disabled = !data.more;
  }
  async function load(force = false) {
    if(busy) return;
    if(loaded && !force) {renderList();return;}
    if(dirty && !window.confirm('Tải lại sẽ bỏ bản chỉnh chưa lưu. Tiếp tục?'))return;
    const data = await api('operations/quest-rewards');rows = data.rows;loaded = true;dirty = false;
    if(selected) {const fresh = rows.find(row => identify(row) === identify(selected));if(fresh)select(fresh, true);}
    renderList();
  }
  node('quest-kind').addEventListener('change', renderList);node('quest-search').addEventListener('input', renderList);
  node('quest-add').addEventListener('click', () => run(() => {capture();if(selected.rewards.length >= 30)throw new Error('Tối đa 30 dòng quà.');selected.rewards.push({id: -3, quantity: 1, options: null});changed();renderBundle();}, node('quest-feedback')));
  node('quest-reset').addEventListener('click', () => run(() => load(true), node('quest-feedback')));
  node('quest-picker-search').addEventListener('submit', event => {event.preventDefault();pickerQuery = event.target.elements.q.value.trim();pickerPage = 1;run(searchItems, node('quest-picker-note'));});
  node('quest-picker-prev').addEventListener('click', () => {pickerPage--;run(searchItems, node('quest-picker-note'));});
  node('quest-picker-next').addEventListener('click', () => {pickerPage++;run(searchItems, node('quest-picker-note'));});
  form.addEventListener('submit', event => {event.preventDefault();run(async () => {
    if(busy || !selected)return;
    const rewards = capture();if(!rewards.length)throw new Error('Cần ít nhất một dòng quà.');
    const body = {kind: selected.kind, target: selected.target, revision: selected.revision, rewards};
    busy = true;form.querySelectorAll('input, select, button').forEach(input => {input.disabled = true;});renderList();status('Đang lưu…');
    try {
      const data = await api('operations/quest-rewards', body);rows = data.rows;dirty = false;busy = false;
      select(rows.find(row => identify(row) === identify(body)), true);status(data.message);
    } catch(error) {
      status(error.uncertain ? 'Chưa nhận được xác nhận. Bấm Lưu lại cùng bản chỉnh để kiểm tra; không tạo lượt nhận quà mới.' : error.message, true);
      if(error.uncertain) message('Chưa xác nhận được lần lưu cấu hình quà nhiệm vụ. Giữ bản chỉnh để thử lại.', true);
    } finally {
      busy = false;form.querySelectorAll('input, select, button').forEach(input => {input.disabled = false;});
      // Restore dependent control states without replacing the administrator’s draft.
      for(const card of node('quest-bundle').children) {const {id, mode, options} = card._questInputs;mode.disabled = Number(id.value) < 0;options.disabled = Number(id.value) < 0 || mode.value !== 'custom';}
      renderList();
    }
  }, node('quest-feedback'));});
  return {load};
})();
async function readQuestRewards(force = false) {await questEditor.load(force);}
