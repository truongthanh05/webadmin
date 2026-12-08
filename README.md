# NRO Admin Update

Bản cập nhật ngày 03/12 thêm whitelist/blacklist IP, giới hạn riêng theo IP, tự động xử lý đăng ký/đăng nhập trong 7 ngày và đổi mật khẩu trong game. Cần cập nhật cả Java, web và **build lại EXE từ `NRONG_Sever`**. Hướng dẫn triển khai và giới hạn kiểm thử tại [DEPLOY_OPERATIONS.md](DEPLOY_OPERATIONS.md).

Bản phát triển riêng từ `../NRONG_source/web`, đối chiếu schema **65 bảng** trong `b_new.sql`. Không thay đổi các tệp trong `web` và không import dump vào database game. `schema-reference.json` chỉ lưu cấu trúc cột, không chứa tài khoản, mật khẩu hay dữ liệu người chơi trong dump.

## Chạy độc lập — hai người, mỗi người một mã

Web chạy độc lập; mở game bằng `SRC_NRO/run-power-v2.bat` như trước. Bản cập nhật launcher tự bật API dùng chung; `web` cũ được giữ nguyên. Tính năng cấp đồ online cần server có phần mở rộng API trong `AdminPanelBridge.java` và `AdminItemGrants.java` (xem mục triển khai bên dưới). Chạy `C:/NRO/webadmin_update/run.bat` riêng để mở web. Cửa sổ này in **USER 1 KEY** và **USER 2 KEY**. Mỗi người chỉ nhập **một mã của mình**, không phải nhập cả hai.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\webadmin_update\run.ps1
```

Vào **http://127.0.0.1:8790**. Xem lại mã mà không mở server web bằng `run.ps1 -ShowKeys`.

- Mỗi lần khởi động bằng `run.bat` hoặc `run.ps1`, web sinh **hai mã ngẫu nhiên mới**, khác nhau và không trùng với bất kỳ mã nào của lần chạy ngay trước. Hai mã được lưu trong `webadmin_update/.panel-key-1` và `.panel-key-2`; không dùng khóa cầu nối Java làm mã đăng nhập web. Mã và phiên đăng nhập cũ hết hiệu lực sau khi khởi động lại.
- Mỗi mã chỉ có **một phiên trình duyệt hoạt động đồng thời**. Hai mã cho phép hai người cùng vào; dùng một mã trong trình duyệt/profil khác khi đang có người dùng sẽ bị từ chối. Nhiều tab cùng cookie của một trình duyệt vẫn là một phiên.
- Đăng xuất bằng nút Khóa panel sẽ giải phóng mã ngay. Nếu đóng trình duyệt/mất kết nối, mã tự rảnh sau tối đa **180 giây** không có heartbeat. Trang gửi heartbeat mỗi 45 giây. Phiên có thời hạn tối đa 12 giờ.
- Không khóa theo IP: hai người cùng mạng hoặc đi qua cùng ngrok vẫn dùng được hai mã độc lập. Đây là giới hạn phiên đồng thời, không phải xác minh danh tính/hardware của người giữ mã.
- Mã gồm 48 ký tự hex được sinh bằng bộ tạo số ngẫu nhiên mật mã. `run.ps1 -ShowKeys` chỉ xem lại mã đang dùng, không đổi mã hoặc mở thêm server. `-InitializeKey` tạo cặp mã mới mà không mở server; không dùng khi panel đang chạy. Nếu cổng hoặc bộ mã đang được panel khác sử dụng, lần chạy thứ hai dừng và giữ mã đang hoạt động.
- Trang và lịch sử hiển thị Quản trị 1/2 để phân biệt người thao tác. Không đưa các tệp mã và `.runtime` vào Git.

PHP cần 8.1+, `pdo_mysql`, `mbstring` và sessions. Khi đặt web ở `C:/NRO/webadmin_update`, web tự tìm cấu hình tại `../NRONG_source/SRC_NRO/Config.properties`, dùng đúng cấu hình MySQL như web cũ. Nếu đặt web cạnh thư mục `SRC_NRO` như bố cục cũ, đường dẫn `../SRC_NRO/Config.properties` vẫn được hỗ trợ. Icon và khóa cầu nối được lấy theo cùng thư mục server đã tìm thấy; không phụ thuộc thư mục đang đứng khi chạy lệnh. Cầu nối live, nếu server đang cung cấp, chỉ được đọc/dùng theo cơ chế cũ; nó vẫn có khóa riêng `web/.panel-key`. Web không cần tài khoản admin game. Riêng API cấp vật phẩm online được bổ sung vào cầu nối server theo yêu cầu, cần cập nhật JAR một lần. `NRO_ADMIN_CONFIG` có thể chỉ định một tệp cấu hình riêng khi cần.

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
- Trong Tài khoản & nhân vật: nút **Cấp vật phẩm / cải trang** hoạt động khi server đang chạy. Chọn ID, số lượng, túi/rương và nhiều option riêng; để trống option thì lấy option mặc định của mẫu. Nhân vật online nhận ngay; nhân vật offline/chưa tải xong/đang giao dịch được lưu quà chờ nhận. Không cần đăng nhập admin game. Không đủ chỗ thì không cấp dở dang; xem Các lượt cấp gần đây để biết kết quả.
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

## Triển khai API cấp đồ trực tiếp

Server bổ sung `SRC_NRO/src/server/AdminItemGrants.java` và mở rộng `AdminPanelBridge.java`. Giữ cổng cầu nối cũ **127.0.0.1:8788**, dùng cùng ba header khóa/database/cổng game như API vàng và hồng ngọc. Hai mã đăng nhập web vẫn là hai mã riêng cho hai người; không dùng tài khoản admin trong game.

### Cài một lần trên VPS

1. Cập nhật hai tệp Java nói trên vào `C:\NROServer\site\NRONG_source\SRC_NRO\src\server`, rồi build/chạy lại server bằng launcher hiện có. Nếu triển khai bằng JAR, dùng JAR đã build mới trong `NRONG_source/outputs/nm_td_v2/SRC_NRO-power-v2.jar`, đặt cùng bộ thư viện lib hiện có và chạy bằng cùng cấu hình trước đây. Không chạy lại một launcher build từ source cũ sau khi chỉ chép JAR mới.
2. Giữ nguyên khóa cầu nối đang dùng. Nếu chạy Java thủ công, cần đặt `NRO_GAME_ADMIN_KEYFILE` tới `C:\NROServer\site\NRONG_source\web\.panel-key`, giống launcher cũ. Không forward cổng 8788 qua ngrok.
3. Cập nhật các tệp web: `AdminWorkbench.php`, `Panel.php`, `router.php`, `public/page.php`, `public/panel.js`, `public/workbench.js`, `public/workbench-dialogs.php`. Giữ nguyên các tệp mã người dùng và `.runtime`. Tắt/mở lại web, tải lại trang bằng Ctrl+F5.
4. Lần khởi động mới tự tạo bảng InnoDB `admin_item_grants` trong database game nếu chưa có. Tài khoản database cần quyền CREATE cho lần đầu. Nếu bảng chưa tạo được, các API cũ vẫn chạy; API cấp đồ trả lỗi khởi tạo, không ghi thẳng kho SQL để thay thế.

Lần cài code API cần khởi động lại server **một lần**. Sau đó mỗi lần cấp không cần dừng server, không cần người nhận đăng xuất và không cần đăng nhập admin game.

### Cách dùng và trạng thái

Chọn nhân vật → Cấp vật phẩm / cải trang → nhập ID, số lượng, nơi nhận và option → **Thực thi cấp vật phẩm**. Trong phần Các lượt cấp gần đây, Làm mới để xem tiến độ:

- **Đã nhận:** server đã ghi inventory và biên nhận trong cùng transaction rồi gửi gói cập nhật túi/rương cho client.
- **Chờ nhận:** nhân vật offline, chưa tải xong hoặc đang giao dịch. Worker của server tự thử cấp khi nhân vật sẵn sàng; không sửa kho SQL của một phiên đang online từ phía web.
- **Không cấp được:** không đủ chỗ hoặc dữ liệu không còn hợp lệ. Không cấp một phần. Dọn túi/rương rồi tạo lượt cấp mới.

Mỗi lượt có UUID. Khi mạng lỗi, bấm lại Thực thi trong cùng hộp thoại để dùng lại UUID và đọc kết quả cũ; không cấp trùng. Đừng đóng hộp thoại để tạo lượt khác trước khi kiểm tra trạng thái của lượt chưa nhận được xác nhận. Biên nhận lưu trong database nên vẫn chống trùng sau khi server khởi động lại.

Vật phẩm không xếp chồng được tách mỗi món một ô. Vật phẩm xếp chồng chia tối đa 99.999 mỗi ô mới; không cộng vào hay thay option của món đang có. Hỗ trợ tối đa 100 dòng option, ID trong danh mục 0–254, giá trị mới 0–32.767 theo giới hạn giao thức hiện tại. Các món đặc biệt hoặc ảnh/layout mới vẫn cần tuân thủ cơ chế game đã có.

Nếu server đang tắt, luồng cấp vào bản lưu cũ vẫn được giữ. Chỉnh/xóa món đã sở hữu và công cụ sửa dữ liệu thô vẫn dùng các điều kiện riêng trước đây; thay đổi này mở cấp món mới qua API, không tự mở toàn bộ thao tác sửa kho trực tiếp khi game đang chạy.

### Kiểm chứng bản API

- `SRC_NRO/test/AdminItemGrantsTest.java`: MySQL tạm cổng 13317/schema `nro_admin_grant_test`, dùng Item/InventoryService thật, bắt gói client: cấp tức thời, nhiều option, tách chồng, rương giữ vị trí, quà chờ, giao dịch/tải dữ liệu, đầy túi, rollback SQL, gửi lại UUID và nhiều quản trị viên đồng thời.
- `tests/live_bridge_checks.py`: kiểm tra web gửi đúng lệnh/header/nhiều option/default, giữ UUID và không rơi về sửa SQL trực tiếp khi cầu nối lỗi. Chỉ dùng socket/HTTP giả lập và SQLite tạm.
- `tests/live_browser.py`: với database test riêng, kiểm tra nút cấp bật lúc game chạy, gửi nhiều option, lịch sử hiển thị kết quả và hai lần submit nhanh chỉ gửi một lệnh.
- Các kiểm tra không truy cập database VPS, không thay thế việc kiểm tra nhận đồ trong client đang chơi trên VPS sau triển khai.

## Vận hành server, quái, IP và giftcode · 01/12/2026

Menu có thêm **Quái theo map**, **Thông báo & bảo trì**, **Vi phạm & IP**, **Quản lý giftcode**. Các thao tác trực tiếp dùng mã xác thực web hiện có, không yêu cầu tài khoản admin trong game. Hai người tiếp tục dùng hai mã riêng, mỗi mã một phiên.

### Cài bản cập nhật

1. Thay mã web trong `webadmin_update` bằng bản mới; giữ `.panel-key-1`, `.panel-key-2` và `.runtime` đang dùng.
2. Cập nhật đầy đủ source trong `SRC_NRO/src`, `build-power-v2.ps1` và tệp mới `AdminBridgeStartup.ps1`, rồi mở lại **`SRC_NRO/run-power-v2.bat` như trước**. File BAT tự build và bật API với đúng khóa nội bộ, không cần mở launcher game khác hoặc chép JAR riêng. Nếu thiếu source API, sẽ báo rõ trước khi chạy game. Không sửa `NRONG_source/web`.
3. Server tự tạo các bảng `admin_control`, `admin_ip_activity`, `admin_security_cases`, `admin_ip_exceptions`, `admin_mob_overrides`, `admin_giftcode_meta`, `admin_giftcode_claims`. Tài khoản DB cần quyền CREATE cho lần cài này. Nếu không khởi tạo được kiểm soát đăng nhập, bản server mới chưa mở cổng game.
4. Build lại Unity từ `NRONG_Sever`: đã cập nhật Controller, GameCanvas, Session_ME, Session_ME2 của cả Game1/Game2. Client mới nhận gói đăng xuất chủ động, ngừng tự đăng nhập và về màn hình nhập tài khoản với lý do. Client EXE cũ vẫn bị server ngắt và chặn vào lại, nhưng có thể hiện thông báo mất kết nối cũ.
5. Chạy `webadmin_update/run.ps1 -ConfigFile 'C:\NROServer\site\NRONG_source\SRC_NRO\Config.properties'`. Với ngrok, thêm `-PublicUrl https://TEN-MIEN-CUA-BAN.ngrok-free.app` như cách chạy trước. Cổng bridge tiếp tục chỉ lắng nghe trên 127.0.0.1, không đưa cổng 8788 ra tunnel.

### Quái theo map

Tìm map → Chỉnh tại ô quái → nhập HP tối đa, sát thương cố định, cấp, % sát thương, % tiềm năng, chu kỳ đánh → Lưu và áp dụng. Sát thương cố định bằng 0 dùng công thức % HP. Cùng một ô quái được cập nhật ở mọi khu; bản lưu được phục hồi khi server khởi động và khi tạo lại map/khu. Nạp đầy HP chỉ áp dụng quái còn sống. Quái đặc biệt vẫn có thể có kỹ năng/công thức riêng. Form cũ bị từ chối nếu quản trị khác đã đổi cấu hình.

### Thông báo, bảo trì và khóa tài khoản

- Thông báo gửi toàn bộ người chơi online hoặc một **ID tài khoản**. Kết quả ghi số người thực sự đang online; không xếp hàng thông báo cho tài khoản offline.
- Bảo trì nhận số phút và lý do, đăng xuất các phiên và chặn đăng nhập/tạo nhân vật. Tiến trình Java và web vẫn chạy; hết giờ tự cho đăng nhập lại. Có nút Mở server ngay. Thời điểm kết thúc lưu DB, nên khởi động lại giữa thời gian bảo trì vẫn giữ thời hạn cũ.
- Khóa tại Sửa tài khoản hoặc mục vận hành: lưu `account.ban`, gửi lý do và ngắt mọi phiên của tài khoản đó ngay. Mở khóa cho phép đăng nhập lại; không tự đăng nhập giúp người chơi.

### Quy tắc IP · cập nhật 03/12/2026

- Mặc định tối đa **5 tài khoản khác nhau / IP / 7 ngày**, cộng chung đăng nhập và đăng ký; cùng một tài khoản chỉ tính một lần. Giới hạn đăng ký riêng là **3 tài khoản / 7 ngày**; giới hạn online là 5 tài khoản/IP. Áp dụng cả tài khoản admin game.
- Thử đăng ký tài khoản thứ 4: không tạo tài khoản thứ 4, đưa IP vào blacklist và khóa 3 tài khoản đã đăng ký trên IP trong cửa sổ 7 ngày. Đăng nhập tài khoản thứ 6 khi chỉ có lịch sử đăng nhập: blacklist IP, giữ nguyên trạng thái khóa của các tài khoản.
- Trường hợp trộn, ví dụ 4 tài khoản đăng nhập và 2 tài khoản mới đăng ký khác nhau: blacklist IP và khóa cả 2 tài khoản đăng ký trong 7 ngày; giữ nguyên trạng thái 4 tài khoản chỉ đăng nhập. Tài khoản đăng ký làm vượt tổng được lưu ở trạng thái khóa, thao tác trả thông báo bị chặn.
- **Whitelist** bỏ giới hạn IP, vẫn kiểm tra mật khẩu, khóa tài khoản và bảo trì. **Blacklist thủ công** chặn mọi đăng nhập/đăng ký từ IP và ngắt phiên trên IP đó, không khóa tài khoản; tài khoản không bị khóa vẫn có thể dùng IP đủ điều kiện khác. Blacklist tự động giữ nguyên đến khi admin xử lý.
- **Giới hạn riêng** chỉnh độc lập tổng tài khoản/7 ngày, đăng ký/7 ngày và online, mỗi giá trị 0–10000; 0 là không giới hạn. Thời hạn 0 là vĩnh viễn, hoặc 1–365 ngày. Hết hạn trở về mặc định 5/3/5. Có mẫu 10/9 và 20/19 để nhập nhanh.
- Mỗi lần chặn tạo/cập nhật hồ sơ **Admin chưa xử lý** với lý do, IP, tài khoản nếu có, số lần và thời gian. Mức độ tăng khi số lần chặn hoặc số tài khoản tăng. Danh sách IP có thể mở để xem tài khoản và sự kiện trong 7 ngày.
- Đánh dấu **Đã xử lý** chỉ cập nhật lịch sử. Muốn mở IP phải chọn whitelist, giới hạn riêng phù hợp hoặc trở về mặc định; lịch sử 7 ngày vẫn giữ nên IP còn vượt mức có thể bị chặn lại. Gỡ blacklist không tự mở tài khoản đã khóa: dùng nút **Khóa/Mở khóa** ngay trong lịch sử tài khoản của IP.
- Dropdown xử lý IP hoạt động cả với hồ sơ chưa có ID tài khoản; chỉ thao tác khóa tài khoản cần ID. Ngoại lệ theo từng tài khoản/IP của bản cũ không còn bỏ qua cách đếm chung; dữ liệu cũ vẫn được giữ. Hoạt động quá 7 ngày không còn tính vào hạn mức; blacklist vẫn cần admin gỡ.
- Database cũ chỉ có `account.ip_address` và lần đăng nhập gần nhất. Server đưa những lần gần nhất còn trong 7 ngày vào dữ liệu nguồn `snapshot`; không tạo giả lịch sử đăng ký. Lịch sử đầy đủ của các luồng đã tích hợp được ghi từ bản mới. Web đăng ký khác hoặc chương trình ghi trực tiếp DB cần tích hợp cùng quy tắc trước khi coi phần đăng ký đó đã được bảo vệ.
- IP đăng ký qua webadmin_update là IP của người thực hiện tạo tài khoản; khi dùng ngrok đã cấu hình đúng, lấy địa chỉ do tunnel thêm vào cuối header. Đây là giám sát lạm dụng tài khoản theo IP, không thay hệ thống chống tấn công mạng ở VPS.

### Giftcode

Tạo mã → chọn số lượt, hạn dùng, trạng thái → thêm vàng/ngọc xanh/hồng ngọc/coupon hoặc vật phẩm/cải trang từ danh mục → nhập số lượng và option → lưu. Hỗ trợ bản nháp, đang lưu hành, tạm dừng, thu hồi; tìm kiếm, sửa và nhân bản mã. Không đổi tên mã đã tạo. `-1` lượt là không giới hạn; `0` là hết lượt. Do cột TIMESTAMP hiện tại, hạn dùng nằm trước năm 2038. Danh sách hiển thị tối đa 1.000 mã gần nhất.

Mỗi nhân vật nhận mỗi mã một lần, giữ cả lịch sử code cũ trong `player.giftcode`. Server đọc DB tại lúc nhận nên sửa thưởng/trạng thái có hiệu lực ngay. Túi đầy, mã hết hạn, tạm dừng, trùng lần nhận hoặc tài nguyên vượt giới hạn đều không trừ lượt và không cấp một phần. Lượt code, biên nhận, túi và tài nguyên được commit cùng transaction; không mất tài nguyên event sẵn có. Khi đang sửa mà có người nhận code, web yêu cầu làm mới lượt còn lại trước khi ghi đè.

### Kiểm tra bản vận hành

- `SRC_NRO/test/AdminOperationsTest.java`: kiểm thử InnoDB riêng tại 13317; chặn đăng ký/đăng nhập thứ 6, đăng ký đồng thời, xử lý hồ sơ/ngoại lệ, phiên bị khóa thật sự đóng, bảo trì và phục hồi thời hạn, quái mọi khu và sau nạp lại, giftcode đầy túi/hết hạn/tạm dừng/nhận trùng/lượt cuối đồng thời/rollback SQL.
- `tests/operations.php`: quota đăng ký khi game tắt, cửa sổ 7 ngày, danh sách vi phạm, IPv6 và nguồn IP tunnel.
- `tests/operations_browser.py`: trình duyệt → web PHP → bridge Java thật → MySQL test; thao tác cả 4 màn hình, bảo trì/mở lại, chỉnh HP, tạo/tạm dừng giftcode, xử lý/mở lại hồ sơ; kiểm tra màn hình nhỏ và lỗi JavaScript.
- Các fixture chỉ dùng schema test riêng, không nhập dữ liệu tài khoản thật và không khởi động thế giới game production. Cần kiểm tra lần cuối bằng client Unity đã build lại sau khi triển khai VPS.

### Sửa lỗi game chạy nhưng các mục mới báo thiếu API

`DB ... · Game đang chạy` chỉ xác nhận truy cập database và cổng game. Nó chưa xác nhận API vận hành. Cập nhật đầy đủ SRC_NRO và mở lại `run-power-v2.bat` bản mới; chờ dòng `NRO admin bridge listening`. Có thể dùng `check-api.ps1 -ConfigFile <file>` để chẩn đoán tiến trình đang chạy khi cần.

Web phân biệt: chưa đọc được khóa nội bộ, không kết nối được cổng API, xác thực không khớp, hoặc JAR đang chạy chưa có route mới. Khóa dùng lại `NRONG_source/web/.panel-key` nếu có; khi không có web cũ, launcher tạo `SRC_NRO/.admin-bridge.key` và web đọc cùng file. Biến `NRO_GAME_ADMIN_KEYFILE` vẫn là override rõ ràng nếu bạn đã tự cấu hình; hai tiến trình cần cùng giá trị. Không dùng mã đăng nhập web làm khóa nội bộ.

`tests/bridge_startup.py` kiểm tra launcher bằng JVM giả lập, JAR có/không có API, quy tắc chọn khóa, thư mục chạy theo config, tránh mở hai game cùng cổng và các loại lỗi bridge; không mở game hoặc database thật.

### Khởi động game theo cách hiện có

Chỉ mở `SRC_NRO/run-power-v2.bat` như trước. `build-power-v2.ps1` gọi `AdminBridgeStartup.ps1` để chọn/tạo khóa dùng chung với web, kiểm tra cổng và kiểm tra các class/route API vừa build. Không gọi PHP hoặc web/run.ps1 nữa. Khóa cũ được giữ; thiếu override hoặc khóa sai sẽ báo rõ, không tự tắt API. JAR vẫn được build vào outputs/nm_td_v2.

`SRC_NRO/test/run_power_startup.py` chạy chính file BAT với javac/JAR thật và game main giả lập trong thư mục tạm. Không mở game hoặc MySQL production; kiểm tra build lần đầu/lần sau, khóa cũ và mới, override, source thiếu API, lỗi cổng và bảo toàn JAR đã có.

## Sửa xác nhận lệnh và thông báo · 02/12/2026

Cập nhật cả source server và web, sau đó vẫn mở `SRC_NRO/run-power-v2.bat` như trước. Thêm `AdminCommands.java`; server tự tạo bảng `admin_operation_receipts`. Không cần nhập SQL hoặc build lại Unity cho bản sửa này.

- Cấp đồ: HTTP ghi yêu cầu vào hàng đợi trước; worker cấp theo biên nhận đã có. Web nhận trạng thái Chờ nhận rồi tự đổi sang Đã nhận khi SQL xác nhận. Nếu phản hồi bị mất/hết giờ, PHP và trình duyệt chỉ đọc lại biên nhận cùng UUID, không tạo lượt cấp khác. Đọc lại kho bị chậm không được biến một lượt đã cấp thành báo lỗi.
- Bảo trì/mở lại: nhận UUID, trả xác nhận đã ghi nhận nhanh rồi thực hiện trong worker. Web theo dõi queued/running/completed; deadline tính từ lúc nhận yêu cầu, gửi lại cùng mã không kéo dài thời gian hoặc ngắt người chơi thêm lượt. Trạng thái API vẫn đọc được khi worker đang chờ lưu/ngắt phiên. Đồng hồ hiển thị dùng thời gian server để tránh lệch giờ máy quản trị.
- Thông báo: gửi hộp thoại OK hiện rõ, dùng gói tin client Game1/Game2 hiện có hỗ trợ và không thay chế độ auto-login/auto-hunt. Số người gửi được chỉ xác nhận khi worker gửi xong; ghi socket lỗi được trả riêng trong số kết nối chưa xác nhận, không đếm thành công. Không dùng dòng InfoMe dễ bị che hoặc trôi đi.
- Không hiển thị `Unexpected end of JSON input`. Phản hồi rỗng/bị cắt hoặc mất kết nối là chưa xác nhận; web kiểm tra biên nhận. Khi server restart giữa một lệnh chưa hoàn tất, giữ trạng thái chưa xác định và không tự phát lại thông báo; kiểm tra game trước khi tạo lượt mới.
- API game chạy bốn luồng HTTP riêng, nên lệnh chậm không giữ hết các truy vấn trạng thái. Giftcode và các chức năng còn lại giữ nguyên luồng xử lý riêng.

Kiểm tra bổ sung: `AdminResponsesTest.java` gồm 27 kiểm tra với InnoDB, khóa nhân vật chậm, HTTP thật và giải mã gói thông báo qua socket; `tests/response_receipts.py` gồm 7 kiểm tra hết giờ/phản hồi rỗng với SQLite; `tests/response_client.js` gồm 13 kiểm tra phân loại phản hồi, giữ UUID, theo dõi biên nhận và lệch đồng hồ; trình duyệt phục hồi cả 3 phản hồi cố ý làm mất, không có lỗi JavaScript và không cấp trùng. Kiểm tra vận hành 54 ca, cấp đồ 29 ca, cầu nối cũ 11 ca và run-power-v2 22 ca vẫn đạt trên fixture riêng.
