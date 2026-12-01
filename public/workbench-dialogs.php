<dialog id="record-dialog" class="record-dialog">
  <form id="record-form" class="stack">
    <div class="section-head"><div><div class="eyebrow" id="record-subtitle"></div><h2 id="record-title">Chỉnh bản ghi</h2></div><button class="subtle" type="button" data-close aria-label="Đóng">×</button></div>
    <p id="record-hint" class="notice"></p><div id="record-fields" class="record-fields"></div>
    <label>Xác nhận tên bảng<input id="record-confirm" autocomplete="off" required placeholder="Nhập đúng tên bảng bên trên"></label>
    <p class="notice error" id="record-error" hidden></p>
    <div class="form-actions"><button id="record-delete" type="button" class="danger">Xóa bản ghi</button><button id="record-clone" type="button">Sao chép thành bản mới</button><button type="submit" class="primary" id="record-save">Lưu thay đổi</button></div>
  </form>
</dialog>
<dialog id="give-dialog"><form id="give-form" class="stack"><div class="section-head"><h2>Cấp vật phẩm / cải trang</h2><button class="subtle" type="button" data-close aria-label="Đóng">×</button></div><p id="give-context" class="muted"></p><div class="fields"><label>ID mẫu vật phẩm<input name="templateId" inputmode="numeric" pattern="[0-9]+" required></label><label>Số lượng<input name="quantity" inputmode="numeric" pattern="[0-9]+" value="1" required></label><label>Nơi nhận<select name="bag"><option value="items_bag">Túi đồ</option><option value="items_box">Rương</option></select></label></div><label>Option riêng (để trống dùng option mặc định)<input name="options" placeholder="50:10,77:5"></label><p class="muted">Dùng ô trống đầu tiên, giữ nguyên các món đang có. Dừng server và tải lại nhân vật trước khi cấp.</p><p id="give-error" class="notice error" hidden></p><button class="primary">Cấp vật phẩm</button></form></dialog>
