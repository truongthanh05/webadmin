'use strict';

// Keep the array index identical to DragonRealm's mask bit, even when sorted by phase.
const readDragonWheel = (() => {
  const form = byId('dragon-form'), map = byId('dragon-map');
  const prices = byId('dragon-prices'), cells = byId('dragon-cells');
  const phases = ['1–14', '15–16', '17–18'];
  const phase = i => i >= 16 ? 2 : i === 4 || i === 12 ? 1 : 0;
  const ring = [17,0,1,2,3,4,5,6,7,16,8,9,10,11,12,13,14,15];
  let revision, slots, sequence = 0;

  function defaults(id) {
    if (id === 1667) return [[50,110],[77,110],[103,110],[5,30],[106,1],[30,1]];
    if (id === 1577) return [[50,100],[77,100],[103,100],[5,30],[30,1]];
  }

  function update() {
    const total = [...prices.querySelectorAll('input')].reduce((sum,n)=>sum+Number(n.value),0);
    byId('dragon-total').textContent = '18 lượt · '+total.toLocaleString('vi-VN')+' HN (chưa gồm phí mở lại)';
    const sums = [0,0,0];
    slots.forEach((s,i)=>{ sums[phase(i)] += Number(s.weight.value); });
    slots.forEach((s,i)=>{
      const sum = sums[phase(i)];
      s.rate.textContent = sum ? luckyPercent.format(Number(s.weight.value)*100/sum)+'%' : '—';
      s.tile.textContent = 'Ô '+(i+1)+' · '+s.label.textContent+' ×'+s.quantity.value;
    });
  }

  function render(data) {
    const cfg = data.config;
    revision = data.revision;
    form.elements.enabled.checked = cfg.enabled;
    form.elements.resetPrice.value = cfg.resetPrice;
    map.replaceChildren(); cells.replaceChildren(); prices.replaceChildren();
    slots = cfg.cells.map((entry,i)=>{
      const item = luckyItemCell(entry.item,data.items);
      const id = item.querySelector('input'), label = item.querySelector('small');
      const quantity = luckyInput(entry.quantity,1,99999), weight = luckyInput(entry.weight,1,1000000);
      const options = rewardOptionControl(()=>id.value,entry.options,'Hắc Long · Ô '+(i+1),100,
        {label:'Mặc định Hắc Long', options:defaults});
      const rate = el('span');
      const tr = row('Ô '+(i+1)+' · '+phases[phase(i)],item,quantity,weight,rate,options);
      const tile = button('',()=>{
        tr.scrollIntoView({block:'center'});
        id.focus({preventScroll:true});
      });
      tile.dataset.phase = phase(i);
      new MutationObserver(update).observe(label,{childList:true});
      return {tr,tile,id,label,quantity,weight,rate,options};
    });
    for (const group of [0,1,2]) slots.forEach((s,i)=>{if(phase(i)===group)cells.append(s.tr);});
    ring.forEach((id,pos)=>{
      const tile = slots[id].tile;
      const col = pos<6 ? pos : pos<10 ? 5 : pos<15 ? 14-pos : 0;
      const line = pos<6 ? 0 : pos<10 ? pos-5 : pos<15 ? 4 : 18-pos;
      tile.style.gridArea = (line+1)+' / '+(col+1);
      map.append(tile);
    });
    map.append(el('strong','HẮC LONG · 18 Ô'));
    cfg.prices.forEach((cost,i)=>{
      const label = el('label','Lượt '+(i+1));
      label.append(luckyInput(cost,1,2147483647)); prices.append(label);
    });
    update();
    form.hidden = false;
  }

  form.addEventListener('input',update);
  form.addEventListener('submit',event=>{
    event.preventDefault();
    const config = {
      enabled:form.elements.enabled.checked, resetPrice:Number(form.elements.resetPrice.value),
      prices:[...prices.querySelectorAll('input')].map(n=>Number(n.value)),
      cells:slots.map(s=>({item:Number(s.id.value),quantity:Number(s.quantity.value),
        weight:Number(s.weight.value),options:s.options.rewardOptions}))
    };
    const save = form.querySelector('[type=submit]');
    save.disabled = true;
    const seq = ++sequence;
    run(async()=>{
      try {
        const data = await api('dragon-wheel',{revision,config});
        if(seq!==sequence)return;
        render(data);
        message('Đã lưu Hắc Long. Người chơi mở lại vòng quay để xem cấu hình mới.');
      } finally {save.disabled = false;}
    });
  });
  return async()=>{
    const seq = ++sequence;
    form.hidden = true;
    const data = await api('dragon-wheel');
    if(seq===sequence)render(data);
  };
})();
