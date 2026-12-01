# NRO Admin Update

Bản phát triển riêng từ `../NRONG_source/web`, đối chiếu schema **65 bảng** trong `b_new.sql`. Không thay đổi các tệp trong `web` và không import dump vào database game. `schema-reference.json` chỉ lưu cấu trúc cột, không chứa tài khoản, mật khẩu hay dữ liệu người chơi trong dump.

## Chạy độc lập — hai người, mỗi người một mã

Không thay đổi `SRC_NRO`, launcher game hay `web` cũ. Chạy `C:/NRO/webadmin_update/run.bat` riêng để mở web. Cửa sổ này in **USER 1 KEY** và **USER 2 KEY**. Mỗi người chỉ nhập **một mã của mình**, không phải nhập cả hai.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\webadmin_update\run.ps1
```

Vào **http://127.0.0.1:8790**. Xem lại mã mà không mở server web bằng `run.ps1 -ShowKeys`.

- Hai mã nằm riêng trong `webadmin_update/.panel-key-1` và `.panel-key-2`; không gọi launcher cũ để tạo mã, không dùng khóa cầu nối Java làm mã đăng nhập web.
- Mỗi mã chỉ có **một phiên trình duyệt hoạt động đồng thời**. Hai mã cho phép hai người cùng vào; dùng một mã trong trình duyệt/profil khác khi đang có người dùng sẽ bị từ chối. Nhiều tab cùng cookie của một trình duyệt vẫn là một phiên.
- Đăng xuất bằng nút Khóa panel sẽ giải phóng mã ngay. Nếu đóng trình duyệt/mất kết nối, mã tự rảnh sau tối đa **180 giây** không có heartbeat. Trang gửi heartbeat mỗi 45 giây. Phiên có thời hạn tối đa 12 giờ.
- Không khóa theo IP: hai người cùng mạng hoặc đi qua cùng ngrok vẫn dùng được hai mã độc lập. Đây là giới hạn phiên đồng thời, không phải xác minh danh tính/hardware của người giữ mã.
- Thay mã của một người trong tệp tương ứng sẽ vô hiệu phiên của người đó mà không ảnh hưởng người còn lại. Mã phải gồm 48 ký tự hex thường, hai mã khác nhau. Dừng panel trước khi đổi tệp; có thể đổi tên tệp mã rồi chạy lại để tạo mã ngẫu nhiên mới.
- Trang và lịch sử hiển thị Quản trị 1/2 để phân biệt người thao tác. Không đưa các tệp mã và `.runtime` vào Git.

PHP cần 8.1+, `pdo_mysql`, `mbstring` và sessions. Khi đặt web ở `C:/NRO/webadmin_update`, web tự tìm cấu hình tại `../NRONG_source/SRC_NRO/Config.properties`, dùng đúng cấu hình MySQL như web cũ. Nếu đặt web cạnh thư mục `SRC_NRO` như bố cục cũ, đường dẫn `../SRC_NRO/Config.properties` vẫn được hỗ trợ. Icon và khóa cầu nối được lấy theo cùng thư mục server đã tìm thấy; không phụ thuộc thư mục đang đứng khi chạy lệnh. Cầu nối live, nếu server đang cung cấp, chỉ được đọc/dùng theo cơ chế cũ; nó vẫn có khóa riêng `web/.panel-key`. Bản mới không sửa hoặc yêu cầu đổi code game. `NRO_ADMIN_CONFIG` có thể chỉ định một tệp cấu hình riêng khi cần.

## Dùng ngrok cho người khác test chung

Bản cũ chỉ chấp nhận Host local nên không chạy đúng qua link ngrok. Bản này hỗ trợ một URL HTTPS public cụ thể, đồng thời vẫn dùng được localhost. Không cần mở PHP trên 0.0.0.0.

1. Ở cửa sổ ngrok, mở tunnel vào **cổng web mới 8790**:

```powershell
ngrok http http://127.0.0.1:8790 --inspect=false
```

2. Lấy URL HTTPS mà ngrok hiển thị, ví dụ `https://your-domain.ngrok-free.app`. Ở cửa sổ khác chạy web với đúng URL đó:

```powershell
.\webadmin_update\run.bat -PublicUrl https://your-domain.ngrok-free.app
```

Hoặc:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\webadmin_update\run.ps1 -Port 8790 -PublicUrl https://your-domain.ngrok-free.app
```

3. Gửi cùng link HTTPS cho hai người, cấp mỗi người một mã riêng. Không đưa mã vào URL. Khi URL ngrok đổi, khởi động lại web với `-PublicUrl` mới. Mỗi người dùng cùng một URL trong phiên; localhost và link public có cookie riêng nên vào cả hai bằng cùng mã sẽ tính là hai phiên và bị chặn.

Host public được đối chiếu chính xác với `-PublicUrl`. Hỗ trợ ngrok giữ nguyên Host và cả cấu hình rewrite Host về local với `X-Forwarded-Host`/`X-Forwarded-Proto`; đọc giá trị cuối của header proto theo cách ngrok nối header. Cookie phiên public có Secure, HttpOnly, SameSite=Strict. CSRF và kiểm tra Origin vẫn bật. Không chấp nhận domain tùy ý hoặc bỏ kiểm tra nguồn.

Các tunnel khác có thể tiếp tục trỏ vào cổng của chúng; admin mới dùng 8790. Nếu bạn đang chạy nhiều tunnel bằng một ngrok agent, có thể ghép `ngrok.example.yml` vào cấu hình có sẵn và chạy các tên tunnel trong cùng agent, ví dụ:

```powershell
ngrok start --all --config C:\Users\truon\AppData\Local\ngrok\ngrok.yml --config .\webadmin_update\ngrok.example.yml
```

Tệp ví dụ chỉ thêm tunnel `admin_update`, không chứa authtoken và không tự sửa cấu hình ngrok của bạn. Số endpoint/agent hoạt động còn theo giới hạn tài khoản ngrok. Chỉ forward cổng web admin; không cần forward MySQL hay cổng cầu nối Java để dùng web.

Tham khảo header/ngrok HTTPS: https://ngrok.com/docs/gateway/endpoints/http#upstream-headers

## Những gì đã thêm

### Tổng quan & thống kê

Số tài khoản, nhân vật, mẫu item, cải trang type 5, bang hội, giftcode và đơn hàng. Biểu đồ tạo tài khoản/nhân vật 14 ngày, phân bố hành tinh, top 10 sức mạnh từ dữ liệu lưu, tài khoản kích hoạt/khóa/admin, tổng số dư và `account.tongnap`, thống kê trạng thái/tổng giá trị đơn hàng.

Thống kê dựa trên database đang cấu hình, không lấy số liệu giả. `tongnap` là tổng trường game ghi nhận; tổng giá trị đơn theo trạng thái không đồng nghĩa doanh thu đã đối soát ngân hàng. Dashboard không gán số người online theo cột đăng nhập có thể bị tồn đọng.

### Dữ liệu toàn hệ thống

Tự phát hiện **mọi bảng hiện có** trong database, nên bảng/cột mới thêm sau này cũng hiện ra. Có tìm bảng theo tên tiếng Việt/tên SQL, lọc từng cột theo chứa/chính xác, sắp xếp, phân trang, xem cấu trúc và khóa ngoại, xuất trang hiện tại ra CSV.

Mở bản ghi để sửa toàn bộ cột, đặt NULL, thêm mới, sao chép một dòng hoặc xóa. Có thể quản lý tài khoản/admin/VIP/tài nguyên, hồ sơ và JSON nhân vật, đệ tử, hướng sức mạnh, chân mệnh, nhiệm vụ, kỹ năng, bang hội, giftcode, map, NPC, mob, shop, vòng quay, dữ liệu website và giao dịch theo các bảng đang có. Bảng không có khóa chính được tìm bằng toàn bộ dòng; nếu có nhiều dòng giống hệt nhau thì chặn sửa để tránh chọn nhầm.

Chọn đúng các trường cần ghi. Khi tạo, trường không chọn sẽ dùng mặc định của database; cột bắt buộc không có mặc định cần điền. Khi sửa, chỉ các trường thay đổi được gửi. Số BIGINT được giữ nguyên dưới dạng chuỗi, không làm tròn qua JavaScript.

Thao tác ghi trực tiếp cần dừng game, tải lại trang rồi mở lại bản ghi. Backend kiểm tra cổng game và giữ cổng trong suốt thao tác, khóa hàng, kiểm tra phiên bản trước khi ghi, dùng transaction và ghi bản trước sửa. Bảng không dùng InnoDB chỉ được xem/xuất. Ràng buộc dữ liệu và khóa ngoại vẫn có hiệu lực.

Công cụ này chỉnh dữ liệu theo schema, **không tự thay đổi thuật toán Java, thêm cột SQL hay sinh ảnh/Unity assets**. Thay đổi JSON phải theo định dạng source game. Xóa trực tiếp ở công cụ nâng cao chỉ áp dụng ràng buộc mà database định nghĩa; muốn xóa nhân vật và dọn các liên kết game theo luồng cũ, dùng nút Xóa nhân vật trong Tài khoản & nhân vật.

### Item & cải trang

Giữ danh mục, ảnh icon, option mặc định và option shop của bản cũ. Thêm nút **Chỉnh tất cả thuộc tính / part / icon** để chỉnh đủ 15 cột `item_template`: ID, type, hành tinh, tên/mô tả, cấp, icon, part, xếp chồng, sức mạnh yêu cầu, giá vàng/ngọc, part đầu/thân/chân.

- Tạo mẫu mới hoặc sao chép dòng; option nằm ở `item_template_option`, sửa riêng trong danh sách bảng. Sao chép một dòng mẫu không tự sao chép các dòng option/shop/part.
- Cải trang là **TYPE=5**. `head/body/leg` là ID part, `icon_id` là ID ảnh; chúng không phải cùng một ID.
- Sửa part/ảnh avatar ở `part`, `head_avatar`. Ảnh icon, layout 33 pose, shader/aura phải có sẵn hoặc được tích hợp riêng trên server và client theo `../NRONG_source/docs/CAITRANG.md`. Những bộ đăng ký bằng Java có thể gán lại part khi server khởi động.
- Trong Tài khoản & nhân vật: nút **Cấp vật phẩm / cải trang** tìm ô trống đầu tiên trong túi/rương, chọn ID, số lượng và option riêng; để trống option thì lấy option mặc định của mẫu. Không ghi đè món đang có. Hết ô trống thì báo lỗi.
- Có thể sửa số lượng và option của món đang sở hữu, hoặc xóa cả cải trang ở bản mới; giữ vị trí các ô khác. Dừng game trước khi chỉnh kho, đăng nhập lại để nhận.

Danh mục template/part thường được game nạp khi khởi động. Một số thay đổi option/shop có cầu nối live như bản cũ; các thay đổi trực tiếp khác cần khởi động lại game. Migration/đăng ký Java có thể đặt lại dữ liệu riêng của chúng, cần chỉnh cơ chế đó nếu muốn đổi hành vi mặc định lâu dài.

### Các chức năng cũ

Giữ quản lý tài khoản, chỉ số nhân vật, shop, boss và hai vòng quay Thượng Đế. Cầu nối online vẫn dùng `127.0.0.1:8788` hoặc `NRO_GAME_ADMIN_PORT`; cần chạy game bằng launcher hiện có. Giao diện thêm lối mở hồ sơ đầy đủ và các bảng dữ liệu liên quan.

### Lịch sử

Hiển thị 150 thao tác thành công gần nhất. `.runtime/audit.jsonl` lưu bản trước sửa và các trường thay đổi cho thao tác dữ liệu nâng cao, cùng trạng thái xác nhận sau commit. Cấp đồ lưu bản kho trước sửa. Các API cũ ghi tên thao tác, không có bản sao đầy đủ từng hàng. Đây không thay thế backup toàn bộ database; chưa có nút tự khôi phục bản ghi vì cần xử lý lại các ràng buộc/liên kết phát sinh.

## Kiểm chứng

Đã kiểm thử trên MySQL 8.4.3 **tạm riêng cổng 13317**, tạo 65 bảng trống từ DDL trong dump và dùng dữ liệu giả. Không import dữ liệu thật. Với MySQL 8, bản DDL dùng cho kiểm thử bọc DEFAULT của cột TEXT trong ngoặc theo cú pháp MySQL; không sửa `b_new.sql` gốc.

- `tests/integration.php`: 22 kiểm tra backend, gồm CRUD, khóa ghép, bảng không có khóa, dòng trùng, xung đột phiên bản, BIGINT signed/unsigned, JSON, cấp/sửa/xóa cải trang và chặn ghi khi game chạy.
- `tests/http_checks.py`: 28 kiểm tra HTTP, gồm hai người/mỗi người một mã, chặn dùng chung mã đồng thời, phiên đăng nhập/đăng xuất, CSRF, ngrok Host/Origin và chặn truy cập tệp riêng.
- `tests/auth_unit.php`: 22 kiểm tra lease, hết hạn, đăng xuất và URL/proxy. `tests/auth_race.py`: 12 tiến trình PHP tranh cùng một mã, đúng một tiến trình được nhận.
- `tests/browser.py`: Chrome headless kiểm tra trang thống kê, tài khoản, danh sách item, đủ 15 cột editor, lưu item, cấp cải trang và bố cục mobile; ảnh kiểm chứng trong `.runtime/screenshots`.
- Kiểm tra cú pháp PHP/JavaScript và parser PowerShell; đối chiếu SHA-256 xác nhận `web` nguyên vẹn.

Các phép kiểm tra này xác nhận web và dữ liệu lưu, chưa thay thế kiểm tra hình ảnh cải trang và hiệu ứng trong client game thật.

## Chạy lại kiểm thử

Chỉ dành cho database tạm. Khởi tạo một datadir MySQL riêng, chạy `mysqld --no-defaults --datadir=<datadir-test> --port=13317 --bind-address=127.0.0.1 --mysqlx=OFF --skip-log-bin`. Không dùng datadir của game.

```powershell
python .\webadmin_update\tests\prepare_schema.py --dump C:\Users\truon\Downloads\b_new.sql
$env:NRO_ADMIN_CONFIG = "$PWD\webadmin_update\.runtime\test-config.properties"
$env:NRO_ADMIN_RUNTIME = "$PWD\webadmin_update\.runtime\test-audit"
php .\webadmin_update\tests\integration.php
```

Script tích hợp chỉ chấp nhận database tên `nro_admin_test` kèm số tùy chọn, host 127.0.0.1, cổng 13317. Script sẽ dọn dữ liệu trong schema test đó trước khi tạo fixtures. Script tạo schema từ chối ghi đè database có sẵn; dùng `--database nro_admin_test3` để tạo schema mới.

Để chạy HTTP/browser tests, mở PHP test server trong cửa sổ riêng, cùng biến cấu hình test:

```powershell
$env:NRO_PANEL_PORT = '18790'
php -d display_errors=0 -S 127.0.0.1:18790 -t webadmin_update/public webadmin_update/router.php
```

Sau đó chạy `python webadmin_update/tests/browser.py` để kiểm tra toàn bộ UI với database test. Browser test cần Chrome/Edge và Python package `websocket-client`. Các biến `NRO_ADMIN_CONFIG` và `NRO_ADMIN_RUNTIME` chỉ dành cho test; mở terminal mới khi chạy panel cho game thật.

### Kiểm thử xác thực và tunnel không cần database

Các kiểm thử hiện tại đã qua 22 trường hợp unit, 28 trường hợp HTTP và 12 client tranh một mã. HTTP test mô phỏng ngrok chuyển HTTP local sau khi ngrok kết thúc TLS; chưa tạo link public để test Internet thực tế. Máy có ngrok 3.39.13, cấu hình ngrok và cấu hình ghép tệp ví dụ đã được kiểm tra hợp lệ. Không sửa cấu hình hoặc chạy tunnel public trong lần sửa này.

```powershell
php webadmin_update/tests/auth_unit.php
python webadmin_update/tests/auth_race.py
```

HTTP test cần PHP server cổng 18790 với `NRO_ADMIN_KEY_DIR` trỏ vào thư mục chứa hai mã **test riêng**, `NRO_ADMIN_RUNTIME` trỏ vào thư mục phiên test và `NRO_ADMIN_PUBLIC_URL=https://test-admin.ngrok-free.app`. Dùng `python webadmin_update/tests/http_checks.py --key-dir <thu-muc-ma-test>`. Kiểm thử này không gọi API ghi database.

## Đường dẫn sau khi chuyển web ra thư mục NRO

`PanelPaths.php` tìm server theo hai bố cục: `NRO/webadmin_update` với `NRO/NRONG_source/SRC_NRO`, hoặc web đặt cạnh `SRC_NRO`. Ưu tiên đường dẫn VPS `C:/NROServer/site/NRONG_source/SRC_NRO` nếu có Config.properties tại đó; sau đó mới thử các bố cục tương đối. `NRO_ADMIN_CONFIG` vẫn có thể chọn file cấu hình riêng; nếu đã đặt biến này nhưng file không tồn tại, web báo đúng đường dẫn thay vì âm thầm chọn database khác.

Không cần sao chép file cấu hình chứa thông tin database vào web. Sau khi cập nhật code, dừng/mở lại `webadmin_update/run.bat`, tải lại trang. Kiểm tra hồi quy đường dẫn: `php webadmin_update/tests/paths.php` (11 trường hợp).

## Cố định cấu hình trên VPS C:\NROServer

Đường dẫn được cung cấp cho bản triển khai này: `C:\NROServer\site\NRONG_source\SRC_NRO\Config.properties`. Bản mới tự nhận đường dẫn đó nếu file tồn tại. Có thể chọn trực tiếp, từ cửa sổ PowerShell đang đứng trong thư mục webadmin_update:

```powershell
.\run.bat -ConfigFile "C:\NROServer\site\NRONG_source\SRC_NRO\Config.properties"
```

Nếu dùng ngrok, giữ thêm `-PublicUrl` của bạn. `-ConfigFile` cũng nhận thư mục SRC_NRO và tự nối tên Config.properties. Cửa sổ chạy web in `Database config:` với đường dẫn thực đã chọn, trước khi mở cổng web. Nếu file không có, launcher dừng và báo rõ đường dẫn, không tự kết nối database khác khi đã chọn file trực tiếp.

Cập nhật `PanelPaths.php` và `run.ps1` từ bản sửa sang thư mục webadmin_update trên VPS, dừng cửa sổ PHP cũ, chạy lại lệnh trên rồi tải lại trang. Không cần sửa Config.properties, web cũ hoặc SRC_NRO. Việc kiểm thử trong workspace xác nhận giải quyết đường dẫn; không xác nhận kết nối MySQL trên VPS khi VPS không được truy cập từ workspace.
