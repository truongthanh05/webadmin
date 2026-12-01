# Cập nhật webadmin và vận hành game · 01/12/2026

Mã đã sửa tại `C:\NRO\webadmin_update`, API tại `NRONG_source/SRC_NRO`, client tại `NRONG_Sever`. Bản JAR đã build ở `NRONG_source/outputs/nm_td_v2/SRC_NRO-power-v2.jar`.

## Đưa lên VPS

1. Sao lưu JAR đang chạy và database, rồi dừng game để thay JAR một lần.
2. Dùng `server/SRC_NRO-power-v2.jar` trong ZIP thay JAR game đang chạy cạnh `Config.properties`. Giữ cấu hình, `data`, `database`, `lib` hiện có.
3. Copy các file trong `webadmin_update` vào thư mục webadmin_update trên VPS. Giữ mã `.panel-key-1`, `.panel-key-2` và thư mục `.runtime` hiện có. ZIP không chứa khóa hoặc dữ liệu tài khoản thật.
4. Chạy game từ đúng thư mục có Config.properties như trước. Bridge dùng `NRO_GAME_ADMIN_KEYFILE` đang có; cổng mặc định 8788 chỉ ở 127.0.0.1. Nếu chạy JAR trực tiếp, cần truyền cùng biến môi trường keyfile trước khi mở game. Server tự thêm các bảng admin và giữ nguyên các bảng game hiện tại.
5. Chạy web:

```powershell
.\run.ps1 -ConfigFile 'C:\NROServer\site\NRONG_source\SRC_NRO\Config.properties'
```

Nếu chia sẻ ngrok, dùng `-PublicUrl 'https://TEN-MIEN-CUA-BAN.ngrok-free.app'`. Mỗi người tiếp tục đăng nhập bằng một trong hai mã riêng của web.

6. Build lại Unity EXE từ project `NRONG_Sever` đã sửa. Phần client trong ZIP có 8 file nguồn, đồng bộ Game1/Game2. EXE mới nhận lệnh đăng xuất và về màn hình nhập tài khoản khi bảo trì/khóa. EXE cũ vẫn bị chặn ở server nhưng có thể hiện hộp thoại mất kết nối.

## Các mục mới

- **Quái theo map:** chọn map và ô quái; chỉnh HP, sát thương, cấp, tiềm năng, chu kỳ đánh. Áp dụng ngay mọi khu và giữ cấu hình sau restart.
- **Thông báo & bảo trì:** thông báo toàn bộ hoặc một tài khoản online; đóng đăng nhập theo số phút, đăng xuất người chơi, tự mở khi hết hạn; mở sớm và khóa/mở khóa tài khoản.
- **Vi phạm & IP:** chặn tài khoản thứ 6 đăng nhập/đăng ký trên IP trong 7 ngày; tối đa 5 online/IP. Nhãn Admin chưa xử lý/Đã xử lý, ghi chú, ngoại lệ có hạn, thu hồi ngoại lệ, khóa tài khoản, mở lại hồ sơ.
- **Giftcode:** tạo/sửa/nhân bản, bản nháp/lưu hành/tạm dừng/thu hồi, hạn dùng, lượt nhận, tài nguyên và item/cải trang có option. Quà và lượt code commit cùng giao dịch.

Đổi nhãn Đã xử lý không tự gỡ chặn. Dữ liệu IP cũ chỉ có snapshot lần đăng nhập gần nhất; lịch sử được ghi từ bản mới. Quy tắc đăng ký bao phủ webadmin_update, không tự sửa website đăng ký khác. Chi tiết giới hạn và cách dùng trong README.md.

## Kết quả kiểm tra

- 54 kiểm tra server vận hành mới, 29 kiểm tra API cấp đồ cũ, 22 kiểm tra web cũ, 11 kiểm tra cầu nối cấp đồ, 10 kiểm tra PHP/IP: đạt trên database test riêng.
- Trình duyệt đã thao tác qua PHP → API Java thật → database test tại cả 4 màn hình, không có lỗi JavaScript, có kiểm tra màn hình nhỏ.
- Toàn bộ Java server và Assembly-CSharp của Unity biên dịch thành công; không thay IP trong Management.cs hoặc Project Settings của bạn.
- Kiểm tra cuối trên VPS bằng EXE mới: thông báo, chỉnh HP quái, bảo trì một phút, khóa một tài khoản test, nhận một giftcode test. Dữ liệu và tiến trình game production không được dùng làm fixture kiểm thử tự động.
