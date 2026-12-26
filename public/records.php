<section id="wallets" class="view records" hidden>
  <div class="heading"><div><div class="eyebrow">VÍ WEB USER</div><h1>Quản lý Coin</h1>
  <p>Top toàn bộ tài khoản có tổng nạp trên 0 đ. Web người chơi chỉ hiện 10 tài khoản đủ điều kiện, có nhân vật và không bị khóa.</p></div></div>
  <div class="card">
    <form id="wallets-search" class="search">
      <select name="mode" aria-label="Danh sách ví"><option value="top">Top nạp toàn bộ</option><option value="all">Tất cả tài khoản</option><option value="audit">Lịch sử chỉnh tay</option></select>
      <input name="q" maxlength="100" type="search" placeholder="Tài khoản, ID tài khoản hoặc nhân vật" aria-label="Tìm ví">
      <button class="primary">Tìm kiếm</button><button type="reset">Đặt lại</button>
    </form>
    <p class="muted" id="wallets-tip">Để chỉnh ví chưa nạp, chọn “Tất cả tài khoản”.</p>
    <div class="scroll"><table><thead id="wallets-head"></thead><tbody id="wallets-rows"></tbody></table></div>
    <div class="records-pager" id="wallets-pages"></div>
  </div>
</section>
<dialog id="wallet-dialog" aria-labelledby="wallet-title">
  <form id="wallet-edit" class="stack">
    <div class="eyebrow">ĐIỀU CHỈNH TRỰC TIẾP</div><h2 id="wallet-title"></h2>
    <?php foreach (['balance'=>'Số dư Coin','vnd'=>'Tổng nạp (đ)'] as $k=>$title): ?>
    <div class="fields">
      <label><?= $title ?><select name="<?= $k ?>Mode"><option value="add">Cộng thêm</option><option value="sub">Trừ bớt</option><option value="set">Đặt thành</option></select></label>
      <label>Giá trị<input type="number" name="<?= $k ?>" min="0" max="9007199254740991" required value="0" step="1"></label>
    </div>
    <?php endforeach; ?>
    <output id="wallet-preview" aria-live="polite"></output>
    <p class="muted">Tổng nạp dùng để xếp hạng. Chỉnh tay không tạo đơn SePay, không tăng mốc thưởng, chuỗi ngày hay phát quà.</p>
    <label>Lý do điều chỉnh<input name="reason" required maxlength="300" autocomplete="off"></label>
    <p data-error class="notice" hidden></p>
    <div class="form-actions"><button type="button" data-close>Hủy</button><button type="submit" class="primary">Xác nhận thay đổi</button></div>
  </form>
</dialog>
<section id="trades" class="view records" hidden>
  <div class="heading"><div><div class="eyebrow">NHẬT KÝ NGƯỜI CHƠI</div><h1>Giao dịch trong game</h1>
    <p>Giao dịch thành công đã lưu, mới nhất trước. Giờ Việt Nam. Nhập hai người để tìm theo cặp ở cả hai chiều.</p></div></div>
  <div class="card">
    <form id="trades-search" class="fields">
      <label>Người A / GD-123<input name="q" maxlength="100" placeholder="Tài khoản, nhân vật, ID"></label>
      <label>Người B<input name="partner" maxlength="100" placeholder="Đối tác bất kỳ"></label>
      <label>Vật phẩm<input name="item" maxlength="100" placeholder="Tên vật phẩm"></label>
      <label>Từ ngày<input name="from" type="date"></label><label>Đến ngày<input name="to" type="date"></label>
      <div class="form-actions"><button class="primary">Lọc</button><button type="reset">Đặt lại</button></div>
    </form>
    <p class="muted">Với bản ghi cũ, tên tài khoản được đối chiếu theo ID nhân vật hiện tại nếu còn dữ liệu.</p>
    <div class="scroll"><table><thead id="trades-head"></thead><tbody id="trades-rows"></tbody></table></div>
    <div class="records-pager" id="trades-pages"></div>
  </div>
</section>
