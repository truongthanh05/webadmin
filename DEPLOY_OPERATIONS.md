# Cập nhật webadmin và vận hành game · 03/12/2026

Mã đã sửa tại `C:\NRO\webadmin_update`, API tại `NRONG_source/SRC_NRO`, client tại `NRONG_Sever`. Bản JAR đã build ở `NRONG_source/outputs/nm_td_v2/SRC_NRO-power-v2.jar`.

## Bản mới nhất: chính sách IP và đổi mật khẩu · 03/12

Gói mới: `IP_SECURITY_PASSWORD_UPDATE_20261203.zip`. Chép source Java/web theo mục triển khai bên dưới và build lại Unity từ `NRONG_Sever`. Các gói ngày 02/12 bên dưới là lịch sử bản sửa trước.

- Thêm whitelist, blacklist thủ công/tự động và giới hạn riêng theo IP. Whitelist bỏ hạn mức IP; blacklist chặn đăng nhập/đăng ký và ngắt phiên trên IP. Blacklist thủ công không khóa tài khoản.
- Mặc định 3 đăng ký, 5 tài khoản khác nhau cộng chung đăng nhập/đăng ký trong 7 ngày, 5 online. Một ID chỉ tính một lần. Thử đăng ký thứ 4: blacklist và khóa 3 tài khoản đăng ký trước, không tạo thứ 4. Đăng nhập thứ 6 nếu chỉ có đăng nhập: blacklist IP, giữ tài khoản. Trộn 4 đăng nhập + 2 đăng ký: blacklist và khóa cả 2 tài khoản đăng ký, giữ 4 tài khoản chỉ đăng nhập.
- Từng IP chỉnh độc lập tổng/đăng ký/online (0 không giới hạn), thời hạn 0 vĩnh viễn hoặc 1–365 ngày. Hết hạn áp dụng mặc định; lịch sử 7 ngày không bị xóa. Gỡ blacklist không tự mở tài khoản đã khóa. Có nút Khóa/Mở khóa trong lịch sử IP; dropdown thao tác IP dùng được cả khi hồ sơ chưa có tài khoản.
- Mục Đổi tài khoản có nút **Đổi mật khẩu** cạnh Q.L.T.K: nhập tài khoản, mật khẩu hiện tại, mật khẩu mới và xác nhận. Server kiểm tra mật khẩu cũ; cập nhật đúng tài khoản đã lưu nếu người dùng đang ghi nhớ.
- Database tự thêm bảng/cột chính sách khi khởi động; không import SQL hay xóa PlayerPrefs. Ngoại lệ từng tài khoản/IP của bản cũ được giữ dữ liệu nhưng không còn bỏ qua cách đếm chung.

Đã build đầy đủ Java và Assembly-CSharp, qua 99 kiểm tra IP/đổi mật khẩu, 22 kiểm tra đăng ký, 48 hồi quy quản trị, 17 kiểm tra PHP; trình duyệt thật qua PHP → Java → MySQL không có lỗi JavaScript và phục hồi 6 phản hồi bị làm mất. Kiểm tra client gồm 264 kiểm tra socket/endpoint, 10 kiểm tra menu, 14 kiểm tra màn hình đổi mật khẩu và 10 kiểm tra tài khoản lưu. Chưa chạy EXE với tài khoản thực trên VPS.

## Bản trước: khóa tài khoản và kết nối lại · 02/12

Gói `ADMIN_BAN_LOGOUT_FIX_20261202.zip` có ba phần: source Java, web và script Unity. Cập nhật Java/web theo các bước bên dưới. **Bản này cần build lại Unity EXE từ project `NRONG_Sever` và sử dụng bản EXE vừa xuất.** Chỉ cập nhật VPS không sửa được phần kết nối trong EXE cũ.

- Khóa/mở tài khoản từ hộp sửa, khóa nhanh và khóa trong hồ sơ vi phạm đều trả biên nhận rồi thực thi trong worker. Khi phản hồi HTTP bị mất, web đọc cùng mã yêu cầu để xác nhận; không báo thất bại chỉ vì server đang chờ ngắt phiên.
- Unity: đóng kết nối xóa hàng đợi và khóa mã hóa; callback/luồng đọc của socket cũ không được tác động socket mới. Áp dụng cả kết nối chính/phụ và Game1/Game2.
- Đăng nhập và “Chơi mới” chờ kết nối bất đồng bộ; thông tin phiên bản/zoom được xếp trước gói đăng nhập. Nhánh chơi khách cũng mở kết nối khi cần.
- Giữ nguyên IP trong `Management.cs`, Project Settings, hình ảnh, dữ liệu tài khoản đã lưu và bố cục menu. Gói không chứa hai file cấu hình Unity này.

Đã biên dịch toàn bộ Java và Assembly-CSharp; kiểm thử socket mã hóa/reconnect 248 kiểm tra, handler đăng nhập/chơi mới 20 kiểm tra, server/biên nhận 39 kiểm tra, PHP phục hồi phản hồi 9 kiểm tra và JavaScript 16 kiểm tra. Trình duyệt phục hồi 5 phản hồi cố ý làm mất, không có lỗi JavaScript. Các bài kiểm thử dùng kết nối/database riêng; chưa xác nhận bằng EXE với tài khoản trên VPS.

## Đưa lên VPS · chỉ dùng run-power-v2.bat

1. Dừng game cũ an toàn theo quy trình đang dùng, sao lưu source và database trước khi chép bản cập nhật.
2. Chép đè phần `NRONG_source/SRC_NRO` trong gói cập nhật vào `C:\NROServer\site\NRONG_source\SRC_NRO`. Cần cả source API trong `src`, `build-power-v2.ps1` và tệp `AdminBridgeStartup.ps1`, cùng class mới `src/server/AdminCommands.java`. Gói không chứa Config.properties, data, database, lib hay khóa riêng.
3. Chép phần `webadmin_update` vào thư mục web đang dùng, ví dụ `C:\NROServer\site\web\webadmin`. Giữ các file mã đăng nhập và thư mục `.runtime` hiện có.
4. **Mở đúng `C:\NROServer\site\NRONG_source\SRC_NRO\run-power-v2.bat` như trước.** Không phải chạy thêm launcher game khác, không cần chép JAR thủ công. File BAT tự build đầy đủ source, kiểm tra API mới và chạy game với khóa nội bộ dùng chung với web.
5. Console trước khi chạy Java hiện `Admin API configured: 127.0.0.1:8788`; sau khi API mở thành công phải thấy `NRO admin bridge listening on 127.0.0.1:8788`.
6. Chạy web trong cửa sổ riêng theo cách đang dùng:

```powershell
.\run.bat -PublicUrl "https://disjoin-bouncy-reversing.ngrok-free.dev" -ConfigFile "C:\NROServer\site\NRONG_source\SRC_NRO\Config.properties"
```

Đổi PublicUrl nếu tên miền ngrok đổi. Hai người tiếp tục dùng hai mã web riêng. **Bản 03/12 có thay đổi client: phải build và phát hành lại toàn bộ thư mục EXE từ `NRONG_Sever` để có đổi mật khẩu và các sửa kết nối.**

### Launcher tự xử lý những gì

- Khóa nội bộ dùng lại `NRONG_source/web/.panel-key` nếu có. Nếu không có, tạo và giữ `SRC_NRO/.admin-bridge.key`; web đọc đúng cùng file. Không cần PHP hoặc launcher web cũ để mở game. Không in giá trị khóa nội bộ ra console.
- Biến `NRO_GAME_ADMIN_KEYFILE` và `NRO_GAME_ADMIN_PORT` vẫn được tôn trọng nếu đã tự cấu hình. Override sai phải được sửa; launcher không âm thầm tắt API để chạy tiếp.
- Kiểm tra cả cổng game và cổng API trước khi build để tránh mở hai tiến trình cùng lúc.
- Nếu thiếu source API mới hoặc AdminPanelBridge còn là bản cũ, báo lỗi trước khi mở game; không ghi đè JAR tốt bằng bản thiếu API.
- JAR tiếp tục nằm ở `NRONG_source/outputs/nm_td_v2/SRC_NRO-power-v2.jar`. Thay file sau khi build thành công, giữ nguyên bản đã xuất nếu build/startup bị lỗi.

Nếu cần chẩn đoán API đang chạy, có thể dùng `check-api.ps1` trong thư mục web; đây chỉ là công cụ kiểm tra, không cần chạy để mở game hoặc web.

## Các mục mới

- **Quái theo map:** chọn map và ô quái; chỉnh HP, sát thương, cấp, tiềm năng, chu kỳ đánh. Áp dụng ngay mọi khu và giữ cấu hình sau restart.
- **Thông báo & bảo trì:** thông báo toàn bộ hoặc một tài khoản online; đóng đăng nhập theo số phút, đăng xuất người chơi, tự mở khi hết hạn; mở sớm và khóa/mở khóa tài khoản.
- **Vi phạm & IP:** mặc định 3 đăng ký/5 tài khoản cộng chung trong 7 ngày/5 online. Whitelist, blacklist, hạn mức riêng, nhãn xử lý, ghi chú và khóa/mở tài khoản ngay trong lịch sử IP. Phân biệt blacklist thủ công, vi phạm chỉ đăng nhập và vi phạm có đăng ký theo quy tắc mới ở đầu tài liệu.
- **Giftcode:** tạo/sửa/nhân bản, bản nháp/lưu hành/tạm dừng/thu hồi, hạn dùng, lượt nhận, tài nguyên và item/cải trang có option. Quà và lượt code commit cùng giao dịch.

Đổi nhãn Đã xử lý không tự gỡ chặn. Dữ liệu IP cũ chỉ có snapshot lần đăng nhập gần nhất; lịch sử được ghi từ bản mới. Quy tắc đăng ký bao phủ game và webadmin_update, không tự sửa website đăng ký khác. Chi tiết giới hạn và cách dùng trong README.md.

## Kết quả kiểm tra

- Kiểm thử trực tiếp run-power-v2.bat bằng javac/JAR thật và game giả lập: tạo/giữ khóa, độc lập PHP, khóa cũ và override, build lại lần hai, source thiếu API, cổng đang dùng và không ghi đè JAR tốt khi lỗi.
- 54 kiểm tra server vận hành mới, 29 kiểm tra API cấp đồ cũ, 22 kiểm tra web cũ, 11 kiểm tra cầu nối cấp đồ, 10 kiểm tra PHP/IP: đạt trên database test riêng.
- Trình duyệt đã thao tác qua PHP → API Java thật → database test tại cả 4 màn hình, không có lỗi JavaScript, có kiểm tra màn hình nhỏ.
- Toàn bộ Java server và Assembly-CSharp của Unity biên dịch thành công; không thay IP trong Management.cs hoặc Project Settings của bạn.
- Kiểm tra cuối trên VPS bằng EXE mới: thông báo, chỉnh HP quái, bảo trì một phút, khóa một tài khoản test, nhận một giftcode test. Dữ liệu và tiến trình game production không được dùng làm fixture kiểm thử tự động.

## Bản sửa phản hồi và thông báo ngày 02/12

Sau khi chép source và web, mở lại game bằng run-power-v2.bat, rồi chạy web/ngrok như hiện có. Server tự tạo bảng biên nhận mới. Bản sửa này không yêu cầu thay EXE Unity.

Cấp đồ hiển thị trạng thái đã ghi nhận/chờ cấp và tự cập nhật khi đã nhận. Bảo trì trả mã yêu cầu trước, web theo dõi tới lúc hoàn tất; gửi lại cùng mã không thực thi thêm hoặc gia hạn bảo trì. Thông báo hiện hộp thoại có nút OK. Khi phản hồi chậm/rỗng, web đọc biên nhận để đối chiếu, không kết luận lỗi chỉ vì hết thời gian chờ.

Nếu cập nhật một phần mà bỏ AdminCommands.java hoặc dùng AdminPanelBridge.java cũ, launcher sẽ dừng và báo thiếu API; cần chép đủ source đi kèm. Các file Config.properties, data, database, lib, mã đăng nhập web và khóa nội bộ vẫn dùng bản hiện có.

Kiểm tra bản phản hồi: 27 kiểm tra server (bao gồm lỗi ghi socket không đếm thành công), 7 kiểm tra PHP hết giờ/phản hồi rỗng, 13 kiểm tra JavaScript và trình duyệt phục hồi cả ba phản hồi cố ý làm mất đều đạt. Các bộ 54 vận hành và 29 cấp đồ cũ vẫn đạt.
