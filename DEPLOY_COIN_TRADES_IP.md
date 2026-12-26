# Triển khai quản lý Coin, giao dịch và lịch sử IP

Dùng cùng nhánh feature/coin-trades-ip của NRONG_source và webadmin_update. Không cần cập nhật Unity hay web user. Web user, panel và game phải dùng chung **đúng database**. Đối chiếu host, port và tên DB hiệu lực của Laravel với SRC_NRO/Config.properties. Nếu SePay đang hoạt động mà không thấy web_coin_accounts hoặc web_coin_ledger, dừng và kiểm tra lại kết nối trước khi chạy. Không tạo ví mới ở một DB khác.

## Trên VPS

1. Bảo trì, chờ lưu nhân vật thành công và dừng server cũ. Ngừng thao tác ví và điều phối thời gian bảo trì thanh toán. Sao lưu DB hiện tại bằng công cụ quản lý MariaDB, kiểm tra khả năng phục hồi bản sao và lưu riêng cấu hình VPS. Không chép DB, khóa admin, .runtime, .env hoặc Config.properties từ máy dev.
2. Cập nhật code cả hai repo, bao gồm SRC_NRO/database/migrations/20261231_admin_wallet_trades.up.sql. Không import b.sql lên DB đang dùng. Không khởi động lại server cũ vì nó dọn giao dịch cũ hơn 3 ngày.
3. Chạy NRONG_source/run.bat ở thư mục gốc. Script truyền -PrepareDatabase rồi --prepare-database cho Java. Chờ khởi động thành công. Nếu có lỗi, dừng và kiểm tra log cùng DB đã chọn trước khi cho người chơi vào. Không bỏ qua lỗi migration.
4. Khởi động lại webadmin_update/run.bat và tải lại trang. Đối chiếu vài tài khoản với số liệu sao lưu, xác nhận Top, tra cứu IP và một giao dịch đã biết. Không cần tạo nạp thử trên dữ liệu thật.
5. Nếu phải lùi phiên bản, bảo toàn các bảng và sao lưu phần dữ liệu phát sinh trước khi làm gì khác. Không nạp đè bản sao cũ lên các giao dịch mới. Tránh chạy bản server có lệnh xóa lịch sử.

## Kiểm tra chỉ đọc

~~~sql
SELECT DATABASE();
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN
 ('web_coin_accounts','web_coin_ledger','admin_coin_adjustments','history_transaction','admin_ip_activity');
SELECT COUNT(*), SUM(balance), SUM(total_vnd) FROM web_coin_accounts;
SELECT COUNT(*), MIN(time_tran), MAX(time_tran) FROM history_transaction;
~~~

Migration mới chỉ dùng CREATE TABLE IF NOT EXISTS cho admin_coin_adjustments, hai bảng ví theo schema của web user và history_transaction. Các bảng có sẵn giữ nguyên dữ liệu, kể cả khi chạy lại. Không tự sửa cấu trúc bảng cũ bị sai. Bảng IP dùng cơ chế khởi tạo có sẵn. Các migration khác trong run.bat vẫn chạy theo logic server hiện hành. Đây không phải công cụ sao chép dữ liệu giữa hai máy hoặc cài toàn bộ hệ thống SePay.

## Vận hành

- Quản lý Coin → Tất cả tài khoản → tìm tên → Điều chỉnh. Cộng, trừ hoặc đặt riêng số dư và tổng nạp. Để nguyên một trường bằng cách chọn Cộng thêm 0. Xem số trước và sau, nhập lý do rồi xác nhận. Ví dụ cộng 1000000 Coin và 500000 đ. Nếu mạng gián đoạn, kiểm tra Lịch sử chỉnh tay trước khi thao tác mới.
- Tổng nạp cập nhật web_coin_accounts.total_vnd. Số dư là balance. Không thay đổi total_coin dùng cho mốc quà, lượt nạp đầu, chuỗi ngày, doanh thu ngân hàng hoặc đơn SePay. Thay đổi số dư có bút toán admin_adjust với order_id=0. Nhật ký lưu cả điều chỉnh chỉ đổi tổng nạp. Ba bảng tài chính này chỉ đọc trong trình sửa bảng chung.
- Top admin gồm mọi tài khoản còn tồn tại có tổng nạp dương. Top công khai vẫn áp dụng bộ lọc và giới hạn 10 của web user.
- Giao dịch trong game → nhập tên tài khoản, nhân vật hoặc GD-123. Có thể lọc theo hai người, vật phẩm, ngày Việt Nam. Bản ghi mới giữ tên và ID tài khoản lúc giao dịch. Bản cũ đối chiếu theo ID nhân vật hiện tại. Dữ liệu đã xóa không thể tự khôi phục. Nhật ký là bản tóm tắt vàng, tên và số lượng vật phẩm mỗi chiều. Nếu DB lỗi, đối chiếu thêm logs/trade-history-pending.jsonl của game. Theo dõi dung lượng vì server không tự xóa lịch sử giao dịch nữa.
- Vi phạm & IP → Tra IP theo tài khoản → nhập chính xác tên đăng nhập → Xem tài khoản hoặc Chỉnh IP. Màu vàng dựa trên hoạt động 7 ngày của tài khoản đang tra hoặc toàn IP nếu không lọc. Từng sự kiện trong chi tiết được đánh dấu riêng. IP lưu lần đầu và lần cuối theo loại hoạt động, không phải từng phiên. Snapshot chỉ phản ánh IP cuối đã biết, không thể khôi phục mọi IP trước khi có ghi nhận.
