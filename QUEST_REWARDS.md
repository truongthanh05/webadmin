# Quản lý quà nhiệm vụ

Trong menu **Quà nhiệm vụ**, chọn nhóm và dòng cần sửa:

| Nhóm | Phạm vi |
| --- | --- |
| Nhiệm vụ chính / Lộ trình | 24 nhiệm vụ, mỗi nhiệm vụ một gói quà |
| Truy nã ngày | 5 ô: 2 dễ, 2 thường, 1 khó |
| Rương truy nã | Hoàn thành 3, 4, 5 truy nã trong ngày |
| Quà nhiệm vụ | Các mốc hoàn thành 5, 10, 15, 20, 24 nhiệm vụ chính |

Mỗi dòng có thể chứa 1–30 phần quà. Dùng **Tìm vật phẩm** để chọn theo tên/ID, hoặc nhập trực tiếp:

| ID | Nhận vào |
| --- | --- |
| -1 | Số dư Vàng |
| -2 | Số dư Ngọc xanh |
| -3 | Số dư Hồng Ngọc |
| -4 | Số dư Coupon |
| Từ 0 | Vật phẩm trong túi đồ |

Vật phẩm có ba chế độ option: mặc định của mẫu, không option, hoặc option riêng dạng `30:1;50:20`. Có thể thêm cùng một ID thành nhiều dòng với option khác nhau. Các giới hạn số dư, chồng vật phẩm và ô túi vẫn theo luật game.

**Lưu phần thưởng** áp dụng ngay cho lượt nhận tiếp theo. Người đang mở bảng game cần đóng/mở lại bảng để lấy số Hồng Ngọc xem trước mới. Lưu cấu hình không đặt lại nhiệm vụ, truy nã, trạng thái đã nhận hay phát bù quà đã nhận. Thưởng truy nã gắn với ngày Việt Nam; thưởng nhiệm vụ chính/mốc chỉ nhận một lần.

Nếu túi đầy hoặc số dư không đủ chỗ nhận cả gói, server không cấp một phần và không đánh dấu đã nhận. Người chơi dọn túi/dùng bớt tài nguyên rồi nhận lại. Tiến độ, toàn bộ quà và biên nhận được lưu trong cùng giao dịch database. Bấm nhận lại hoặc mất phản hồi không cấp trùng quà.

Hai quản trị viên sửa cùng mốc: bản cũ bị từ chối và bản đang nhập được giữ để đối chiếu. Nếu web chưa nhận được xác nhận lưu, bấm Lưu lại cùng bản chỉnh; server xác nhận bản đã lưu mà không tăng phiên bản thêm lần nữa. Mỗi thay đổi được lưu bản trước/sau trong `quest_reward_changes`, đồng thời dùng nhật ký thao tác web hiện có.

## Cập nhật VPS

1. Dừng game an toàn, sao lưu database hiện tại.
2. Cập nhật đầy đủ source server `NRONG_source` và thư mục `webadmin_update`.
3. Chạy **`SRC_NRO/run.bat` một lần** để build và nâng cấp cấu trúc database hiện tại. Không import lại `b.sql`.
4. Khởi động lại web admin bằng launcher đang dùng, mở mục **Quà nhiệm vụ**. Những lần khởi động game sau dùng `run-power-v2.bat` như cũ.

Luồng `PowerV2Startup` hiện có gọi phần chuẩn bị bảng nhiệm vụ. Bản này thêm hai cột `rewards_json`, `revision` vào `quest_reward_config`, cùng hai bảng `quest_reward_receipts` (chống nhận trùng) và `quest_reward_changes` (lịch sử cấu hình). Dòng cấu hình cũ chưa có gói JSON tiếp tục dùng số Hồng Ngọc đã lưu. Việc nâng cấp chạy lại được; không xóa/reset dữ liệu hay bit đã nhận của người chơi. Cấu hình quà được nạp lại cả khi khởi động thông thường.

## Giới hạn hiển thị của client

**Không sửa Unity.** Client hiện tại chỉ vẽ dòng Hồng Ngọc trong khung phần thưởng; gói chỉ có vật phẩm sẽ hiển thị số Hồng Ngọc là 0. Khi nhận, server vẫn cấp đủ mọi phần quà và gửi thông báo chi tiết bằng luồng thông báo sẵn có. Muốn khung đó vẽ nhiều loại quà/biểu tượng sẽ cần một thay đổi Unity riêng.

## Kiểm thử

- Build server: `SRC_NRO/build-power-v2.ps1` (không truyền `-StartServer` hoặc `-PrepareDatabase`).
- Trình duyệt: `node tests/quest_rewards_browser.mjs` trong `webadmin_update`. Dùng DOM/JavaScript thật, API giả lập; không kết nối game/database.
- Java: `QuestRewardsTest`, `QuestGrantsFailureTest`, `QuestBridgeTest` trong `SRC_NRO/test`. Dùng fixture tổng hợp, chỉ cho phép MySQL riêng ở `127.0.0.1:23317` với datadir `outputs/svip-qa/mysql`, schema tạm tên `qa_quest_rewards_*`. Bộ kiểm thử tự xóa schema do nó tạo. Không chạy bằng cấu hình database game.
