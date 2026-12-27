<?php
$key = basename($_SERVER['SCRIPT_NAME']) === 'project.php' ? 'project' : 'store';
$title = $key === 'project' ? 'گزارش فروش پروژه‌ای' : 'گزارش فروش فروشگاهی';
$totalTarget = array_sum(array_column($rows, 'target'));
$totalSale = array_sum(array_column($rows, 'sale'));
$totalInvoices = array_sum(array_column($rows, 'invoice_count'));
$totalCustomers = array_sum(array_column($rows, 'customer_count'));
$totalItems = array_sum(array_column($rows, 'invoice_item_count'));
$progress = $totalTarget > 0 ? ($totalSale / $totalTarget) * 100 : 0;
$rankedRows = $rows;
usort($rankedRows, static fn($a, $b) => $b['sale'] <=> $a['sale']);
$rankBySeller = [];
foreach ($rankedRows as $index => $person) $rankBySeller[(int) $person['seller_id']] = $index + 1;
layout_header($title);
?>
<section class="hero">
<div>
<small>نیل به هدف</small>
<h2><?= e($title) ?></h2>
<form class="filters" method="get">
<label>سال شمسی<input name="year" type="number" min="1300" max="1600" value="<?= e($year) ?>"></label>
<label>ماه<input name="month" type="number" min="1" max="12" value="<?= e((int) $month) ?>"></label>
<button type="submit">اعمال</button>
</form>
</div>
<div class="gauge"><strong><?= number_format($progress, 1) ?>٪</strong><span>تحقق کل هدف ماه</span></div>
</section>
<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<section class="summary">
<article><small>فروش خالص تحقق‌یافته</small><b><?= money_fa($totalSale) ?></b></article>
<article><small>تارگت ماهانه</small><b><?= money_fa($totalTarget) ?></b></article>
<article><small>درصد تحقق</small><b><?= number_format($progress, 1) ?>٪</b></article>
<article><small>تعداد فاکتور</small><b><?= money_fa($totalInvoices) ?></b></article>
<article><small>تعداد مشتری</small><b><?= money_fa($totalCustomers) ?></b></article>
<article><small>تعداد ردیف کالا</small><b><?= money_fa($totalItems) ?></b></article>
</section>
<section class="cards">
<?php foreach ($rows as $person): ?>
<article class="seller">
<div class="seller-head">
<div class="avatar-wrap">
<img class="avatar-photo" src="photo.php?rank=<?= e($rankBySeller[(int) $person['seller_id']] ?? 0) ?>" alt="" onerror="this.remove()">
<div class="avatar"><?= e(mb_substr($person['seller_name'], 0, 1, 'UTF-8')) ?></div>
</div>
<div><h3><?= e($person['seller_name']) ?></h3><small>رتبه فروش: <?= e($rankBySeller[(int) $person['seller_id']] ?? '-') ?> | کد پرسنلی: <?= e($person['seller_id']) ?></small></div>
</div>
<div class="percent"><?= number_format($person['progress'], 1) ?>٪</div>
<div class="progress"><i style="width:<?= max(0, min(100, $person['progress'])) ?>%"></i></div>
<div class="metrics">
<span>فروش خالص: <?= money_fa($person['sale']) ?></span>
<span>تارگت: <?= money_fa($person['target']) ?></span>
<span>فاکتور: <?= money_fa($person['invoice_count']) ?></span>
<span>مشتری: <?= money_fa($person['customer_count']) ?></span>
</div>
</article>
<?php endforeach; ?>
</section>
<section class="chart-panel">
<h2>مقایسه فروش خالص و تارگت پرسنل</h2>
<canvas id="salesChart"></canvas>
</section>
<script>
const reportRows = <?= json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
new Chart(document.getElementById('salesChart'), {
 type: 'bar',
 data: {
  labels: reportRows.map(row => row.seller_name),
  datasets: [
   {label: 'فروش خالص', data: reportRows.map(row => Number(row.sale))},
   {label: 'تارگت', data: reportRows.map(row => Number(row.target))}
  ]
 },
 options: {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {legend: {position: 'bottom'}},
  scales: {y: {beginAtZero: true, ticks: {callback: value => new Intl.NumberFormat('fa-IR').format(value)}}}
 }
});
</script>
<?php layout_footer(); ?>
