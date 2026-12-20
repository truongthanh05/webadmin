<section id="quest-rewards" class="view" hidden>
  <div class="heading"><div><div class="eyebrow">NHIỆM VỤ &amp; PHẦN THƯỞNG</div><h1>Quà nhiệm vụ</h1>
    <p>Chỉnh quà nhiệm vụ chính, truy nã ngày, rương truy nã và các mốc hoàn thành. Áp dụng cho lượt nhận tiếp theo.</p></div></div>
  <p class="notice">Giữ nguyên tiến độ và quà đã nhận. Tài nguyên cộng vào số dư, vật phẩm vào túi; túi đầy sẽ chưa nhận và không mất lượt.</p>
  <div class="split">
    <div class="card stack">
      <label>Nhóm thưởng<select id="quest-kind"><option value="">Tất cả · 37 dòng thưởng</option><option value="main">Nhiệm vụ chính · 24 nhiệm vụ</option><option value="daily">Truy nã ngày · 5 ô</option><option value="chest">Rương truy nã · mốc 3, 4, 5</option><option value="milestone">Quà nhiệm vụ · mốc 5, 10, 15, 20, 24</option></select></label>
      <label>Tìm nhiệm vụ<input id="quest-search" type="search" placeholder="Tên nhiệm vụ hoặc số mốc"></label>
      <p id="quest-count" class="muted" aria-live="polite"></p>
      <div class="scroll"><table><thead><tr><th>Nhiệm vụ / mốc</th><th>Quà đang áp dụng</th><th></th></tr></thead><tbody id="quest-list"></tbody></table></div>
    </div>
    <div class="card stack">
      <p id="quest-empty" class="muted">Chọn một nhiệm vụ hoặc mốc để chỉnh phần thưởng.</p>
      <form id="quest-form" class="stack" hidden>
        <h2 id="quest-title"></h2><p id="quest-detail" class="muted"></p>
        <div id="quest-bundle" class="stack"></div>
        <div class="form-actions"><button id="quest-add" type="button">+ Thêm quà</button><button id="quest-reset" type="button">Tải lại mốc này</button></div>
        <p class="muted">ID: -1 Vàng, -2 Ngọc xanh, -3 Hồng Ngọc, -4 Coupon. ID từ 0 là vật phẩm. Option để mặc định hoặc nhập dạng 30:1;50:20. Chọn “Không option” để bỏ chỉ số.</p>
        <p class="notice">Bảng nhiệm vụ của client hiện tại chỉ vẽ dòng Hồng Ngọc. Server vẫn cấp đầy đủ gói quà bên trên và báo chi tiết khi nhận. Không cần sửa Unity.</p>
        <p id="quest-feedback" class="notice" aria-live="polite" hidden></p>
        <div class="form-actions"><button id="quest-save" class="primary" type="submit">Lưu phần thưởng</button></div>
      </form>
    </div>
  </div>
  <dialog id="quest-picker">
    <div class="section-head"><h2>Tìm vật phẩm thưởng</h2><button type="button" data-close>Đóng</button></div>
    <form id="quest-picker-search" class="search"><input name="q" placeholder="Tên vật phẩm, cải trang hoặc ID" aria-label="Tìm vật phẩm"><button>Tìm</button></form>
    <p id="quest-picker-note" class="muted" aria-live="polite"></p>
    <div class="scroll"><table><thead><tr><th>ID</th><th>Vật phẩm</th><th></th></tr></thead><tbody id="quest-picker-rows"></tbody></table></div>
    <div class="pagination"><button id="quest-picker-prev" type="button">← Trước</button><button id="quest-picker-next" type="button">Tiếp →</button></div>
  </dialog>
</section>
