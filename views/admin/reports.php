<?php require __DIR__.'/partials/header.php'; ?>
<div class="admin-page-head"><div><h1>Báo cáo</h1><p>Doanh thu chỉ tính các đơn đã hoàn thành.</p></div><a class="btn btn-outline-secondary" href="<?= e(url('/admin/reports/orders.csv')) ?>">Xuất CSV đơn hàng</a></div>
<form class="admin-card admin-filters" method="get"><label>Năm <input class="form-control" type="number" min="2000" max="2100" name="year" value="<?= (int)$year ?>"></label><label>Tháng <select class="form-select" name="month"><?php for($i=1;$i<=12;$i++): ?><option value="<?= $i ?>" <?= $month===$i?'selected':'' ?>><?= $i ?></option><?php endfor; ?></select></label><button class="btn btn-danger">Xem báo cáo</button></form>
<div class="row g-3 mb-3">
    <div class="col-xl-4 col-md-6"><section class="admin-card"><h2>Doanh thu 12 tháng gần nhất</h2><?php if ($monthly): ?><div class="chart-wrap"><canvas id="monthly-revenue-chart"></canvas></div><?php else: ?><p class="text-secondary mb-0">Chưa có dữ liệu</p><?php endif; ?></section></div>
    <div class="col-xl-4 col-md-6"><section class="admin-card"><h2>Doanh thu theo ngày trong tháng</h2><?php if ($daily): ?><div class="chart-wrap"><canvas id="daily-revenue-chart"></canvas></div><?php else: ?><p class="text-secondary mb-0">Chưa có dữ liệu</p><?php endif; ?></section></div>
    <div class="col-xl-4"><section class="admin-card"><h2>10 sản phẩm bán chạy</h2><?php if ($bestSellers): ?><div class="chart-wrap"><canvas id="best-sellers-chart"></canvas></div><?php else: ?><p class="text-secondary mb-0">Chưa có dữ liệu</p><?php endif; ?></section></div>
</div>
<div class="row g-3"><div class="col-md-4"><section class="admin-card"><h2>Tháng <?= (int)$month ?>/<?= (int)$year ?></h2><p><?= (int)$total['orders'] ?> đơn hoàn thành</p><strong><?= e(format_price($total['revenue'])) ?></strong></section></div><div class="col-md-8"><section class="admin-card"><h2>Doanh thu theo ngày</h2><div class="table-responsive"><table class="table"><thead><tr><th>Ngày</th><th>Đơn</th><th>Doanh thu</th></tr></thead><tbody><?php foreach($daily as $r): ?><tr><td><?= e(date('d/m/Y',strtotime($r['day']))) ?></td><td><?= (int)$r['order_count'] ?></td><td><?= e(format_price($r['revenue'])) ?></td></tr><?php endforeach; ?></tbody></table></div></section></div><div class="col-md-6"><section class="admin-card"><h2>12 tháng gần nhất</h2><?php foreach($monthly as $r): ?><p><?= e($r['month']) ?> · <?= (int)$r['order_count'] ?> đơn · <?= e(format_price($r['revenue'])) ?></p><?php endforeach; ?></section></div><div class="col-md-6"><section class="admin-card"><h2>10 sản phẩm bán chạy</h2><?php foreach($bestSellers as $r): ?><p><?= e($r['product_name']) ?> · <?= (int)$r['quantity'] ?> sản phẩm · <?= e(format_price($r['revenue'])) ?></p><?php endforeach; ?></section></div></div>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const viMoney = value => new Intl.NumberFormat('vi-VN').format(value) + ' ₫';
const chartOptions = {responsive:true, maintainAspectRatio:false, plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true,ticks:{callback:viMoney}}}};
<?php if ($monthly): ?>
new Chart(document.getElementById('monthly-revenue-chart'), {type:'bar', data:{labels:<?= json_encode(array_column($monthly, 'month'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, datasets:[{data:<?= json_encode(array_map('floatval', array_column($monthly, 'revenue')), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, backgroundColor:'#b42318', borderRadius:5}]}, options:chartOptions});
<?php endif; ?>
<?php if ($daily): ?>
new Chart(document.getElementById('daily-revenue-chart'), {type:'line', data:{labels:<?= json_encode(array_map(static fn($r) => date('d/m', strtotime($r['day'])), $daily), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, datasets:[{data:<?= json_encode(array_map('floatval', array_column($daily, 'revenue')), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, borderColor:'#b42318', backgroundColor:'rgba(180,35,24,.10)', fill:true, tension:.3, pointRadius:3}]}, options:chartOptions});
<?php endif; ?>
<?php if ($bestSellers): ?>
new Chart(document.getElementById('best-sellers-chart'), {type:'bar', data:{labels:<?= json_encode(array_column($bestSellers, 'product_name'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, datasets:[{data:<?= json_encode(array_map('intval', array_column($bestSellers, 'quantity')), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, backgroundColor:'#b42318', borderRadius:5}]}, options:{...chartOptions,indexAxis:'y',scales:{x:{beginAtZero:true,ticks:{precision:0}}}}});
<?php endif; ?>
</script>
<?php require __DIR__.'/partials/footer.php'; ?>
