<?php
/** @var bool $loggedIn Authentication result supplied by router.php. */
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>NRO · Trung tâm quản trị</title>
  <link rel="stylesheet" href="/panel.css">
  <link rel="stylesheet" href="/workbench.css">
  <link rel="stylesheet" href="/operations.css">
  <link rel="stylesheet" href="/records.css?v=<?= filemtime(__DIR__ . '/records.css') ?>">
  <link rel="stylesheet" href="/payments.css?v=<?= filemtime(__DIR__ . '/payments.css') ?>">
  <?php if ($loggedIn): ?>
    <meta name="panel-csrf" content="<?= $escape($_SESSION['csrf']) ?>">
    <script src="/panel.js?v=<?= filemtime(__DIR__ . '/panel.js') ?>" defer></script>
    <script src="/dragon.js?v=<?= filemtime(__DIR__ . '/dragon.js') ?>" defer></script>
    <script src="/workbench.js?v=<?= filemtime(__DIR__ . '/workbench.js') ?>" defer></script>
    <script src="/operations.js?v=<?= filemtime(__DIR__ . '/operations.js') ?>" defer></script>
    <script src="/records.js?v=<?= filemtime(__DIR__ . '/records.js') ?>" defer></script>
    <script src="/payments.js?v=<?= filemtime(__DIR__ . '/payments.js') ?>" defer></script>
    <script src="/quests.js?v=<?= filemtime(__DIR__ . '/quests.js') ?>" defer></script>
  <?php endif; ?>
</head>
<body>
<?php if (!$loggedIn): ?>
  <main class="login">
    <div class="login-emblem" aria-hidden="true">N</div>
    <div class="eyebrow">NRO · ADMIN CONSOLE</div>
    <h1>Chào quản trị viên.</h1>
    <p>Nhập mã riêng được cấp cho bạn. Mỗi mã dùng cho một phiên đăng nhập; hai người dùng hai mã khác nhau.</p>
    <form action="/login" method="post" class="stack">
      <label><span>Mã truy cập của bạn</span><input name="key" type="password" required maxlength="48" autocomplete="off" placeholder="Nhập một mã được cấp riêng"></label>
      <?php if (isset($_SESSION['login_error'])): ?>
        <p class="notice error"><?= $escape($_SESSION['login_error']) ?></p>
        <?php unset($_SESSION['login_error']); ?>
      <?php endif; ?>
      <button class="primary">Vào bảng điều khiển →</button>
    </form>
  </main>
<?php else: ?>
  <header class="top">
    <div class="brand"><span class="mark" aria-hidden="true">N</span><div><strong>NRO Console</strong><small>Trung tâm quản trị game</small></div></div>
    <div class="status-tools"><span id="status" class="badge" aria-live="polite">Đang kiểm tra database</span>
      <span class="badge">Quản trị <?= (int) $_SESSION['admin_user'] ?></span>
      <button id="refresh" class="subtle" type="button">Làm mới</button>
      <button id="logout" class="subtle" type="button">Khóa panel</button>
    </div>
  </header>
  <main class="workspace">
    <nav class="tabs" aria-label="Mục quản trị">
      <div class="nav-label">KHÔNG GIAN QUẢN TRỊ</div>
      <button type="button" class="tab selected" data-view="dashboard" aria-pressed="true">◈ Tổng quan &amp; thống kê</button>
      <button type="button" class="tab" data-view="accounts" aria-pressed="false">Tài khoản &amp; nhân vật</button>
      <button type="button" class="tab" data-view="catalog" aria-pressed="false">Item &amp; cải trang</button>
      <button type="button" class="tab" data-view="bosses" aria-pressed="false">Quản lý boss</button>
      <button type="button" class="tab" data-view="mobs" aria-pressed="false">Quái theo map</button>
      <button type="button" class="tab" data-view="giftcodes" aria-pressed="false">Quản lý giftcode</button>
      <button type="button" class="tab" data-view="quest-rewards" aria-pressed="false">Quà nhiệm vụ</button>
      <button type="button" class="tab" data-view="shops" aria-pressed="false">Quản lý shop</button>
      <button type="button" class="tab" data-view="payments" aria-pressed="false">Nạp Coin · SePay</button>
      <button type="button" class="tab" data-view="wallets" aria-pressed="false">Quản lý Coin</button>
      <button type="button" class="tab" data-view="trades" aria-pressed="false">Giao dịch trong game</button>
      <button type="button" class="tab" data-view="lucky" aria-pressed="false">Vòng quay Thượng Đế</button>
      <button type="button" class="tab" data-view="dragon" aria-pressed="false">Vòng quay Hắc Long</button>
      <div class="nav-label">CÔNG CỤ NÂNG CAO</div>
      <button type="button" class="tab" data-view="control" aria-pressed="false">Thông báo &amp; bảo trì</button>
      <button type="button" class="tab" data-view="security" aria-pressed="false">Vi phạm &amp; IP</button>
      <button type="button" class="tab" data-view="database" aria-pressed="false">Dữ liệu toàn hệ thống</button>
      <button type="button" class="tab" data-view="history" aria-pressed="false">Lịch sử thay đổi</button>
      <div class="nav-footer"><span class="online-dot"></span> Mã riêng · Phiên riêng<br><small>Admin Update · Database workspace</small></div>
    </nav>
    <p id="notice" class="notice" aria-live="polite" hidden></p>
    <?php require __DIR__ . '/workbench.php'; ?>
    <?php require __DIR__ . '/operations.php'; require __DIR__ . '/payments.php'; require __DIR__ . '/records.php'; ?>
    <?php require __DIR__ . '/quests.php'; ?>
    <section id="dragon" class="view" hidden>
      <div class="heading"><div><h1>Vòng quay Hắc Long</h1><p>Quà vào hành trang. Mỗi ô chỉ trúng một lần trong một vòng.</p></div></div>
      <form id="dragon-form" class="stack" hidden>
        <div class="card section-head">
          <label class="check"><input type="checkbox" name="enabled"> Bật vòng quay</label>
          <label>Phí mở vòng mới (HN)<input type="number" name="resetPrice" min="0" max="2147483647" required></label>
          <strong id="dragon-total"></strong>
        </div>
        <div class="card">
          <h2>Quà theo vị trí trên vòng quay</h2>
          <p>Chọn ô để đến dòng chỉnh sửa. Các ô mở theo nhóm, lần lượt ở lượt 1–14, 15–16 và 17–18.</p>
          <div id="dragon-map" aria-label="Vị trí phần thưởng"></div>
          <p class="muted">Tỷ lệ trong bảng tính lúc bắt đầu mỗi nhóm. Khi một ô đã trúng, tỷ lệ các ô còn lại được tính lại theo trọng số. Trọng số bằng nhau cho cơ hội như nhau. Mặc định của Gohan và Cánh đã gồm chỉ số đặc biệt. Khi đặt option riêng, danh sách mới thay toàn bộ mặc định.</p>
          <div class="scroll"><table><thead><tr><th>Ô / Lượt</th><th>ID vật phẩm</th><th>Số lượng</th><th>Trọng số</th><th>Tỷ lệ đầu nhóm</th><th>Option riêng</th></tr></thead><tbody id="dragon-cells"></tbody></table></div>
        </div>
        <div class="card">
          <h2>Giá từng lượt quay (Hồng Ngọc)</h2>
          <p class="muted">Giá tính theo số lần đã quay, độc lập với vị trí ô trúng.</p>
          <div id="dragon-prices"></div>
        </div>
        <div class="card section-head">
          <p>Lưu sẽ áp dụng cho các lượt tiếp theo, kể cả vòng đang chơi. Ô đã nhận vẫn được đánh dấu.</p>
          <button class="primary" type="submit">Lưu cấu hình Hắc Long</button>
        </div>
      </form>
    </section>
    <section id="lucky" class="view" hidden>
      <div class="heading"><div><h1>Vòng quay Thượng Đế</h1><p>Hai vòng có cấu hình riêng. Nhóm cơ bản chiếm 79%. Ngọc Rồng 7 sao có sẵn 0,978% và nhận thêm phần chưa dùng trong 21% dành cho VIP.</p></div></div>
      <div class="card"><label>Vòng quay <select id="lucky-wheel"><option value="0">Thượng Đế thường · vé 821 / icon 7390</option><option value="1">Thượng Đế cao cấp · vé 820 / icon 7389</option></select></label></div>
      <div class="card" id="vip-reset-card" hidden>
        <div class="section-head"><h2>Điểm bảo hiểm cao cấp</h2>
          <button type="button" class="danger" id="vip-reset-open">Reset điểm cao cấp toàn server</button>
        </div>
        <p class="muted">Chỉ đưa điểm bảo hiểm vé 820 về 0. Giữ nguyên điểm vòng thường, vé, lượt quay, bảng xếp hạng và mốc đổi quà.</p>
        <p id="vip-reset-result" role="status" hidden></p>
      </div>
      <dialog id="vip-reset-dialog" aria-labelledby="vip-reset-title">
        <h2 id="vip-reset-title">Xác nhận lần 1/2</h2>
        <p>Đưa điểm bảo hiểm Thượng Đế cao cấp của <strong id="vip-reset-count"></strong> về <strong>0</strong>?</p>
        <p>Người chơi sẽ mất điểm cao cấp chưa đổi quà. Thao tác này không có nút hoàn tác.</p>
        <label id="vip-reset-label" hidden>Nhập <strong>RESET VIP</strong> để xác nhận lần cuối
          <input id="vip-reset-phrase" autocomplete="off" spellcheck="false">
        </label>
        <p class="muted">Xác nhận có hiệu lực trong 2 phút. Nếu điểm thay đổi, bạn cần kiểm tra lại từ đầu.</p>
        <div class="form-actions">
          <button type="button" id="vip-reset-cancel" autofocus>Hủy</button>
          <button type="button" id="vip-reset-next" class="danger">Xác nhận lần 1</button>
          <button type="button" id="vip-reset-apply" class="danger" hidden disabled>Đưa tất cả điểm cao cấp về 0</button>
        </div>
      </dialog>
      <form id="lucky-form" class="stack">
        <div class="card"><div class="fields">
          <label class="check"><input type="checkbox" name="enabled">Bật vòng quay</label>
          <label>Mốc bảo hiểm<input name="pity" type="number" min="1" max="1000000000" required></label>
          <label class="check"><input type="checkbox" name="shopEnabled">Mở Shop vé của vòng này</label>
          <input name="ticketCurrency" type="hidden"><input name="ticketPrice" type="hidden">
        </div><p class="muted">1 vé = 1 lượt. Quay vàng chỉ ở vòng thường: 2.000 thỏi × 500 triệu = 1.000 tỷ vàng cho 70 lượt, phần lẻ được giữ chính xác giữa các lần quay.</p></div>
        <div class="card"><div class="section-head"><h2>Shop vé · vật phẩm bán riêng</h2><button id="lucky-add-shop" type="button">+ Thêm món bán</button></div><p class="muted">Quản lý riêng tại NPC Thượng Đế. Giá tính cho một lượt mua. Nếu chọn Thỏi Vàng, nhập số thỏi. Game trừ thỏi khóa trước, thiếu mới trừ thỏi thường. Có thể dùng cùng ID với option khác nhau. Tối đa 50 dòng mỗi vòng.</p><div class="scroll"><table><thead><tr><th>ID vật phẩm</th><th>Số lượng / lượt</th><th>Loại tiền</th><th>Giá / lượt</th><th>Option riêng</th><th></th></tr></thead><tbody id="lucky-shop"></tbody></table></div></div>
        <div class="card"><h2>Phần thưởng cơ bản</h2><div class="scroll"><table><thead><tr><th>Vật phẩm</th><th>Tỷ lệ / lượt</th><th>Option riêng</th></tr></thead><tbody id="lucky-base"></tbody></table></div></div>
        <div class="card"><div class="section-head"><h2>Vật phẩm VIP</h2><button id="lucky-add-vip" type="button">+ Thêm vật phẩm</button></div><p id="lucky-rate" class="notice"></p><div class="scroll"><table><thead><tr><th>ID vật phẩm</th><th>Số lượng</th><th>Tỷ lệ %</th><th>Quà bảo hiểm</th><th>Option riêng</th><th></th></tr></thead><tbody id="lucky-vip"></tbody></table></div><p class="muted">Bật Quà bảo hiểm để cho người chơi chọn món này khi đủ điểm. Chọn Chỉnh option để thêm từng dòng chỉ số. Dùng mặc định để nhận chỉ số gốc của vật phẩm.</p></div>
        <div class="card"><div class="section-head"><h2>Đổi vật phẩm lấy vé</h2><button id="lucky-add-exchange" type="button">+ Thêm quy đổi</button></div><p>Mỗi lần đổi tiêu thụ 1 món trong túi, nhận loại vé và số lượng bên dưới. Mặc định chỉ xét ID. Nếu đặt điều kiện, món đem đổi phải có đủ các option đúng giá trị, có thể có thêm dòng khác. Option vé nhận được đặt riêng. Kiểm tra cả hai vòng vì NPC dùng chung danh sách đổi vé.</p><div class="scroll"><table><thead><tr><th>ID vật phẩm đem đổi</th><th>Điều kiện option</th><th>Vé nhận</th><th>Số vé</th><th>Option vé nhận</th><th></th></tr></thead><tbody id="lucky-exchange"></tbody></table></div></div>
        <div class="form-actions"><button class="primary">Lưu cấu hình vòng này</button></div>
      </form>
    </section>
    <section id="accounts" class="view" hidden>
      <div class="heading">
        <div><h1>Tài khoản &amp; nhân vật</h1><p>Tạo tài khoản test, chỉnh tài nguyên, chỉ số gốc và vật phẩm đang sở hữu.</p></div>
        <button id="new-account" class="primary" type="button">+ Tạo tài khoản</button>
      </div>
      <div class="split">
        <div class="card">
          <form id="account-search" class="search">
            <input aria-label="Tìm tài khoản" name="q" placeholder="Tên đăng nhập, nhân vật, ID" maxlength="100">
            <button>Tìm</button>
          </form>
          <div class="scroll"><table><thead><tr><th>Tài khoản</th><th>Nhân vật</th><th></th></tr></thead><tbody id="account-rows"></tbody></table></div>
        </div>
        <div class="card" id="character">
          <p id="character-empty" class="muted">Chọn một nhân vật từ danh sách.</p>
          <div id="character-detail" hidden>
            <div class="section-head">
              <h2 id="character-name"></h2>
              <div class="status-tools"><span id="character-race" class="badge"></span>
                <button id="player-advanced" type="button">Sửa hồ sơ đầy đủ</button>
                <button id="delete-player" class="danger" type="button" aria-describedby="delete-player-note" disabled>Xóa nhân vật</button>
              </div>
            </div>
            <p class="muted" id="character-mode"></p>
            <p class="muted" id="delete-player-note" hidden>Dừng server game rồi bấm Làm mới để xóa nhân vật.</p>
            <form id="stats-form">
              <div class="section-head"><h3>Tài nguyên</h3><button type="button" id="fill-resources">Điền tối đa vàng và ngọc</button></div>
              <div class="fields">
              <?php foreach (array_slice(Panel::STATS, 0, 4, true) as $key => [$label, , , , $max]): ?>
                <label><?= $escape($label) ?><input name="<?= $key ?>" inputmode="numeric" pattern="[0-9]+" data-max="<?= $max ?>" required></label>
              <?php endforeach; ?>
              </div>
              <h3>Chỉ số gốc</h3>
              <div class="fields">
              <?php foreach (array_slice(Panel::STATS, 4, null, true) as $key => [$label, , , , $max]): ?>
                <label><?= $escape($label) ?><input name="<?= $key ?>" inputmode="numeric" pattern="[0-9]+" data-max="<?= $max ?>" required></label>
              <?php endforeach; ?>
              </div>
              <div class="form-actions">
                <label class="check"><input name="refill" type="checkbox"> Nạp HP/KI về mức gốc đã nhập</label>
                <button id="save-stats" class="primary">Lưu chỉ số</button>
              </div>
            </form>
            <div class="section-head">
              <h3>Vật phẩm sở hữu</h3>
              <button id="give-item" type="button">+ Cấp vật phẩm / cải trang</button>
              <select id="bag" aria-label="Kho nhân vật">
                <option value="items_body">Đang trang bị</option>
                <option value="items_bag">Túi đồ</option>
                <option value="items_box">Rương</option>
              </select>
            </div>
            <p class="muted" id="inventory-source"></p>
            <div class="scroll"><table><thead><tr><th>Ô</th><th>Vật phẩm</th><th>SL</th><th></th></tr></thead><tbody id="owned-rows"></tbody></table></div><div id="grant-history" class="scroll"></div>
          </div>
        </div>
      </div>
    </section>
    <section id="catalog" class="view" hidden>
      <div class="heading">
        <div><h1>Item &amp; cải trang</h1><p>Tra vật phẩm, sửa chỉ số, tên, icon, part đầu/thân/chân và tạo mẫu mới trong công cụ dữ liệu.</p></div><div class="status-tools"><button type="button" data-open-table="item_template">Chỉnh toàn bộ thuộc tính</button><button type="button" class="primary" data-new-table="item_template">+ Tạo item / cải trang</button></div>
      </div>
      <div class="split">
        <div class="card">
          <form id="catalog-search" class="search">
            <input aria-label="Tìm mẫu vật phẩm" name="q" placeholder="Tên hoặc ID mẫu" maxlength="100">
            <select aria-label="Loại vật phẩm" name="kind"><option value="">Tất cả</option><option value="costume">Cải trang · type 5</option><option value="item">Item khác</option></select>
            <button>Tìm</button>
          </form>
          <div class="scroll"><table><thead><tr><th>ID</th><th>Mẫu</th><th>Type</th><th></th></tr></thead><tbody id="catalog-rows"></tbody></table></div>
          <div class="pagination"><button id="prev" type="button">← Trước</button><span id="page-number"></span><button id="next" type="button">Sau →</button></div>
        </div>
        <div id="template" class="card"><p class="muted">Chọn một mẫu để xem thông tin và những dòng bán trong shop.</p></div>
      </div>
    </section>
    <section id="bosses" class="view" hidden>
      <div class="heading"><div><h1>Quản lý boss</h1><p>Chỉnh map xuất hiện, đồ rơi, chỉ số và kỹ năng của boss thế giới.</p></div></div>
      <div class="split">
        <div class="card">
          <label>Tìm boss <input id="boss-search" type="search" placeholder="Tên hoặc ID boss" maxlength="80"></label>
          <div class="scroll"><table><thead><tr><th>Boss</th><th>Xuất hiện</th><th></th></tr></thead><tbody id="boss-rows"></tbody></table></div>
        </div>
        <div class="card">
          <p id="boss-placeholder" class="muted">Chọn boss để xem cấu hình.</p>
          <form id="boss-form" class="stack" hidden>
            <div class="section-head">
              <div><h2 id="boss-name"></h2><p id="boss-positions" class="muted"></p></div>
              <button id="boss-respawn" type="button">Hồi sinh ngay</button>
            </div>
            <label class="check"><input type="checkbox" name="enabled"> Cho phép boss xuất hiện</label>
            <section id="boss-spawn" class="stack" hidden>
              <p id="boss-spawn-follow" class="muted" hidden></p>
              <label id="boss-spawn-mode">Map xuất hiện
                <select name="spawnMode"><option value="default">Dùng map gốc</option><option value="custom">Chọn map</option></select>
              </label>
              <p id="boss-spawn-summary" class="muted" hidden></p>
              <div id="boss-spawn-editor" class="stack" hidden>
                <div class="search"><select name="spawnMap" aria-label="Chọn map công khai"></select><button id="boss-add-map" type="button">+ Thêm map</button></div>
                <ul id="boss-spawn-maps" class="boss-map-list" aria-label="Map đã chọn"></ul>
                <p class="muted">Boss chọn ngẫu nhiên một map đã lưu và một khu khi xuất hiện. Dùng Hồi sinh ngay để thử cấu hình.</p>
              </div>
            </section>
            <label>Đồ rơi khi hạ boss
              <select name="dropMode"><option value="default">Dùng bảng gốc</option><option value="custom">Dùng bảng tùy chỉnh</option></select>
            </label>
            <div id="boss-drop-summary" class="muted"></div>
            <div id="boss-drop-editor" hidden>
              <div class="section-head"><p class="muted">Mỗi món tính tỷ lệ riêng. Bảng trống sẽ không rơi vật phẩm.</p><button id="boss-add-drop" type="button">+ Thêm vật phẩm</button></div>
              <div class="scroll"><table class="boss-drops"><thead><tr><th>Vật phẩm</th><th>Số lượng</th><th>Tỷ lệ (%)</th><th>Option riêng</th><th></th></tr></thead><tbody id="boss-drop-rows"></tbody></table></div>
            </div>
            <section id="boss-combat" class="stack" hidden>
              <div class="section-head"><h3>Chỉ số và kỹ năng</h3></div>
              <div class="fields">
                <label id="boss-form-picker">Dạng boss <select name="combatForm"></select></label>
                <label>Nguồn cấu hình <select name="combatMode"><option value="default">Dùng cấu hình gốc</option><option value="custom">Tùy chỉnh</option></select></label>
              </div>
              <fieldset id="boss-combat-editor" class="stack">
                <legend class="sr-only">Chỉ số gốc và danh sách kỹ năng</legend>
                <div class="fields">
                  <label>HP gốc <input name="bossHp" type="number" min="1" required></label>
                  <label>KI gốc <input name="bossMp" type="number" min="1" max="2000000000" required></label>
                  <label>Sức đánh gốc <input name="bossDamage" type="number" min="1" max="2000000000" required></label>
                  <label>Giáp gốc <input name="bossArmor" type="number" min="0" max="100000000000000" aria-describedby="boss-armor-help" required></label>
                  <label>Chí mạng (%) <input name="bossCrit" type="number" min="0" max="100" required></label>
                </div>
                <p id="boss-armor-help" class="muted">Game tính 1 giáp gốc thành 4 giáp.</p>
                <div class="section-head"><p id="boss-default-hp" class="muted" hidden></p><button id="boss-add-skill" type="button">+ Thêm kỹ năng</button></div>
                <div class="scroll"><table class="boss-skills"><thead><tr><th>Kỹ năng</th><th>Cấp</th><th>Hồi chiêu (ms)</th><th></th></tr></thead><tbody id="boss-skill-rows"></tbody></table></div>
              </fieldset>
              <p class="muted">Nút Lưu cấu hình sẽ lưu chỉ số và kỹ năng cho dạng đang chọn.</p>
            </section>
            <div class="form-actions"><button type="submit" class="primary">Lưu cấu hình</button></div>
          </form>
        </div>
      </div>
    </section>
    <section id="shops" class="view" hidden>
      <div class="heading"><div><h1>Quản lý shop NPC</h1><p>Chọn NPC và tab bán để thêm, xóa hoặc chỉnh giá và số lượng mỗi lần mua.</p></div></div>
      <div class="split">
        <div class="card">
          <label>Tìm cửa hàng <input id="shop-search" type="search" placeholder="Tên NPC hoặc mã shop" maxlength="80"></label>
          <div class="scroll"><table><thead><tr><th>Cửa hàng</th><th></th></tr></thead><tbody id="shop-rows"></tbody></table></div>
        </div>
        <div class="card">
          <p id="shop-placeholder" class="muted">Chọn một cửa hàng để xem các tab.</p>
          <div id="shop-detail" class="stack" hidden>
            <div class="section-head"><h2 id="shop-name"></h2><button id="shop-add-listing" type="button">+ Thêm vật phẩm</button></div>
            <label>Tab bán đồ <select id="shop-tab"></select></label>
            <p id="shop-tab-note" class="muted" hidden></p>
            <div class="scroll"><table><thead><tr><th>Vật phẩm</th><th>Giá mỗi lần</th><th>Số lượng</th><th></th></tr></thead><tbody id="shop-listing-rows"></tbody></table></div>
          </div>
        </div>
      </div>
    </section>
  </main>
  <dialog id="shop-item-dialog">
    <div class="section-head"><h2>Chọn vật phẩm bán</h2><button class="subtle" type="button" data-close aria-label="Đóng">×</button></div>
    <form id="shop-item-search" class="stack">
      <div class="search"><input aria-label="Tìm vật phẩm" name="q" placeholder="Tên hoặc ID vật phẩm" maxlength="100" required><button>Tìm</button></div>
      <p class="notice error" data-error hidden></p>
    </form>
    <div class="scroll"><table><tbody id="shop-item-rows"></tbody></table></div>
  </dialog>
  <dialog id="shop-listing-dialog">
    <div class="section-head"><h2 id="shop-listing-title"></h2><button class="subtle" type="button" data-close aria-label="Đóng">×</button></div>
    <form id="shop-listing-form" class="stack">
      <p id="shop-listing-item" class="muted"></p>
      <div class="fields">
        <label id="shop-cost-field">Giá mỗi lần mua <input name="cost" type="number" min="0" max="2147483647" required></label>
        <label id="shop-currency-field">Thanh toán bằng <select name="currency"><option value="0">Vàng</option><option value="1">Ngọc xanh</option><option value="3">Hồng ngọc</option><option value="4">Coupon</option><option value="5">Thỏi vàng</option></select></label>
        <label id="shop-material-field">ID icon thanh toán <input name="paymentIcon" type="number" min="0" max="32767" required></label>
        <label>Số lượng nhận <input name="quantity" type="number" min="1" max="65535" required></label>
      </div>
      <p id="shop-listing-note" class="muted" hidden></p>
      <label class="check"><input type="checkbox" name="selling"> Đang bán trong game</label>
      <p class="notice error" data-error hidden></p>
      <div class="form-actions"><button id="shop-delete-listing" class="danger" type="button">Xóa khỏi shop</button><button class="primary" type="submit">Lưu dòng bán</button></div>
    </form>
  </dialog>
  <dialog id="boss-item-dialog">
    <div class="section-head"><h2>Chọn vật phẩm rơi</h2><button class="subtle" type="button" data-close aria-label="Đóng">×</button></div>
    <form id="boss-item-search">
      <div class="search"><input aria-label="Tìm vật phẩm rơi" name="q" placeholder="Tên hoặc ID vật phẩm" maxlength="100" required><button>Tìm</button></div>
      <p id="boss-item-error" class="notice error" data-error hidden></p>
    </form>
    <div class="scroll"><table><thead><tr><th>Vật phẩm</th><th></th></tr></thead><tbody id="boss-item-rows"></tbody></table></div>
  </dialog>
  <dialog id="account-dialog">
    <form id="account-form" class="stack">
      <div class="section-head"><h2 id="account-title"></h2><button class="subtle" type="button" data-close aria-label="Đóng">×</button></div>
      <p id="account-context" class="muted"></p>
      <label>Tên đăng nhập <input name="username" maxlength="20" autocomplete="off"></label>
      <label>Mật khẩu game <input name="password" type="password" maxlength="64" autocomplete="new-password"></label>
      <div id="account-flags" class="check-group">
        <label class="check"><input name="active" type="checkbox"> Đã kích hoạt</label>
        <label class="check"><input name="ban" type="checkbox"> Khóa đăng nhập</label>
      </div>
      <p class="notice error" data-error hidden></p>
      <div class="form-actions"><button class="primary">Lưu tài khoản</button></div>
    </form>
  </dialog>
  <dialog id="option-dialog">
    <form id="option-form" class="stack">
      <div class="section-head"><h2>Chỉnh option</h2><button class="subtle" type="button" data-close aria-label="Đóng">×</button></div>
      <p id="option-context" class="muted"></p>
      <label id="owned-quantity-label" hidden>Số lượng<input id="owned-quantity" inputmode="numeric" pattern="[0-9]+"></label>
      <div class="check-group" id="effect-options"></div>
      <div class="section-head"><h3>Dòng chỉ số</h3><button id="new-option" type="button">+ Thêm dòng</button></div>
      <p class="muted">Có thể chọn đồng thời HP/KI/sức đánh cộng số và cộng %. Chí mạng dùng điểm % theo source.</p>
      <div id="option-rows" class="option-list"></div>
      <p class="notice error" data-error hidden></p>
      <div class="form-actions"><button id="remove-item" class="danger" type="button" hidden>Xóa món khỏi kho</button><button id="save-options" class="primary">Lưu option</button></div>
    </form>
  </dialog>
  <?php require __DIR__ . '/workbench-dialogs.php'; ?>
<?php endif; ?>
</body>
</html>
