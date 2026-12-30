<?php
declare(strict_types=1);

$key = basename($_SERVER['SCRIPT_NAME']) === 'project.php' ? 'project' : 'store';
$title = $key === 'project' ? 'فروش پروژه‌ای' : 'فروش فروشگاهی';
$reportCaption = $key === 'project' ? 'گزارش فروش پروژه‌ای' : 'گزارش فروش فروشگاهی';

$totalTarget = array_sum(array_column($rows, 'target'));
$totalSale = array_sum(array_column($rows, 'sale'));
$totalTargetToday = array_sum(array_column($rows, 'target_today'));
$progress = $totalTarget > 0 ? ($totalSale / $totalTarget) * 100 : 0;
$dailyProgress = $totalTargetToday > 0 ? ($totalSale / $totalTargetToday) * 100 : 0;
$remaining = max(0, $totalTarget - $totalSale);
$lastSaleDay = (int) ($rows[0]['last_sale_day'] ?? 0);
$daysInMonth = (int) ($rows[0]['days_in_month'] ?? PowerBiData::daysInJalaliMonth((int) $month));
$salesAvailable = !isset($rows[0]) || (bool) ($rows[0]['sales_available'] ?? true);
$reportWarnings = PowerBiData::reportWarnings();
if ($reportWarnings) {
    $error = implode(' | ', array_filter(array_merge([$error], $reportWarnings)));
}

$leftCount = (int) ceil(count($rows) / 2);
$leftRows = array_slice($rows, 0, $leftCount);
$rightRows = array_slice($rows, $leftCount);
if ($key === 'project' && count($rows) === 1) {
    $leftRows = [];
    $rightRows = $rows;
}

$lastUpdatedText = 'نامشخص';
try {
    $lastUpdatedRaw = PowerBiData::lastUpdated();
    if ($lastUpdatedRaw) {
        $formatter = new IntlDateFormatter(
            'fa_IR@calendar=persian',
            IntlDateFormatter::NONE,
            IntlDateFormatter::SHORT,
            'Asia/Tehran',
            IntlDateFormatter::TRADITIONAL,
            'yyyy/MM/dd HH:mm'
        );
        $lastUpdatedText = $formatter->format(new DateTimeImmutable($lastUpdatedRaw)) ?: $lastUpdatedRaw;
    }
} catch (Throwable $exception) {
    $error = $error ?: ('دریافت زمان آخرین به‌روزرسانی ناموفق بود: ' . $exception->getMessage());
}

$monthText = (string) $year . '/' . str_pad((string) (int) $month, 2, '0', STR_PAD_LEFT);
$moneyMillions = static fn(float|int $amount): string => number_format((float) $amount / 1000000, 0, '.', ',');
$percentText = static fn(float|int $value): string => number_format((float) $value, 1, '.', ',') . '٪';

layout_header($reportCaption);

$renderPeople = static function (array $people) use ($moneyMillions, $percentText): void {
    foreach ($people as $person) {
        $progressValue = (float) $person['progress'];
        $dailyValue = (float) $person['daily_progress'];
        $rank = (int) $person['rank'];
        ?>
        <article class="seller-card" data-seller-id="<?= e($person['seller_id']) ?>" data-seller-name="<?= e($person['seller_name']) ?>" data-target="<?= e($person['target']) ?>" data-sale="<?= e($person['sale']) ?>" data-target-today="<?= e($person['target_today']) ?>" data-last-sale-day="<?= e($person['last_sale_day']) ?>" data-days-in-month="<?= e($person['days_in_month']) ?>" data-sales-available="<?= !empty($person['sales_available']) ? '1' : '0' ?>">
            <div class="seller-card-top">
                <div class="seller-progress"><?= !empty($person['sales_available']) ? e($percentText($progressValue)) : '—' ?></div>
                <div class="seller-identity">
                    <strong><?= e($person['seller_name']) ?></strong>
                    <small>رتبه <?= e($rank) ?></small>
                </div>
                <div class="seller-photo-wrap">
                    <div class="seller-person-photo">
                        <div class="seller-avatar"><?= e(mb_substr($person['seller_name'], 0, 1, 'UTF-8')) ?></div>
                        <img class="seller-photo" src="photo.php?seller_id=<?= e($person['seller_id']) ?>" alt="<?= e($person['seller_name']) ?>" loading="lazy" onerror="this.style.display='none'">
                    </div>
                    <div class="seller-rank-photo">
                        <img src="photo.php?rank=<?= e($rank) ?>" alt="تصویر رتبه <?= e($rank) ?>" loading="lazy" onload="this.nextElementSibling.style.display='none'" onerror="this.style.display='none'">
                        <span class="seller-medal rank-<?= min(3, max(1, $rank)) ?>"><?= e($rank) ?></span>
                    </div>
                </div>
            </div>
            <div class="seller-progress-track">
                <span style="width:<?= e(max(0, min(100, $progressValue))) ?>%"></span>
            </div>
            <div class="seller-card-metrics">
                <div><small>تحقق روز</small><b><?= !empty($person['sales_available']) && $person['target_today'] > 0 ? e($percentText($dailyValue)) : '—' ?></b></div>
                <div><small>هدف</small><b><?= e($moneyMillions($person['target'])) ?></b></div>
                <div><small>فروش</small><b><?= !empty($person['sales_available']) ? e($moneyMillions($person['sale'])) : '—' ?></b></div>
            </div>
        </article>
        <?php
    }
};
?>
<section class="report-header">
    <div class="etl-status">
        <span class="status-dot"></span>
        <span>آخرین بروزرسانی: <strong><?= e($lastUpdatedText) ?></strong></span>
    </div>

    <div class="report-brand">
        <span class="brand-symbol" aria-hidden="true">
            <svg viewBox="0 0 64 64" role="img">
                <circle cx="27" cy="36" r="20" fill="none" stroke="#1b9ed2" stroke-width="5"/>
                <circle cx="27" cy="36" r="11" fill="none" stroke="#ffffff" stroke-width="4"/>
                <circle cx="27" cy="36" r="3.5" fill="#22d6c3"/>
                <path d="M29 34L53 10M42 10h11v11" fill="none" stroke="#e9f4ff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M42 10l11 11" stroke="#f4b24c" stroke-width="3" stroke-linecap="round"/>
            </svg>
        </span>
        <div><span>داشبورد عملکرد</span><h2>نیل به هدف</h2></div>
    </div>

    <form class="period-filter" method="get">
        <label for="year">سال / ماه</label>
        <input id="year" name="year" type="number" min="1300" max="1600" value="<?= e($year) ?>" aria-label="سال شمسی">
        <select name="month" aria-label="ماه شمسی">
            <?php for ($m = 1; $m <= 12; $m++): ?>
                <option value="<?= $m ?>" <?= $m === (int) $month ? 'selected' : '' ?>><?= e(str_pad((string) $m, 2, '0', STR_PAD_LEFT)) ?></option>
            <?php endfor; ?>
        </select>
        <button type="submit" aria-label="اعمال بازه">اعمال</button>
    </form>
</section>

<?php if ($error): ?><p class="error report-error"><?= e($error) ?></p><?php endif; ?>

<div class="report-section-heading">
    <div class="section-title"><span class="section-icon"><?= $key === 'store' ? '▤' : '▥' ?></span><h2><?= e($title) ?></h2></div>
    <div class="report-meta">
        <span class="people-count-chip">تعداد پرسنل: <?= e(count($rows)) ?></span>
        <span class="period-chip"><?= e($monthText) ?></span>
    </div>
</div>

<?php if (!$rows): ?>
    <section class="empty-report">
        <strong>برای این بازه داده‌ای جهت نمایش وجود ندارد.</strong>
        <p>فهرست پرسنل، فایل Target.xlsx و اتصال به منبع DWH را بررسی کنید.</p>
    </section>
<?php else: ?>
<section class="dashboard-grid">
    <div class="people-column people-column-left">
        <?php $renderPeople($leftRows); ?>
    </div>

    <section class="performance-panel">
        <div class="performance-heading" id="performance-heading">عملکرد کل فروش</div>
        <div class="main-gauge" style="--gauge-value:<?= e(max(0, min(100, $progress))) ?>%;">
            <div class="gauge-inner">
                <strong id="performance-progress"><?= $salesAvailable ? e($percentText($progress)) : '—' ?></strong>
                <span id="performance-subtitle">تحقق هدف ماه</span>
            </div>
        </div>

        <div class="performance-stats">
            <div><small>هدف ماه</small><strong id="performance-target"><?= e($moneyMillions($totalTarget)) ?></strong></div>
            <div><small>فروش کل</small><strong id="performance-sale"><?= $salesAvailable ? e($moneyMillions($totalSale)) : '—' ?></strong></div>
        </div>

        <div class="remaining-box">
            <div><small>مانده تا هدف</small><strong id="performance-remaining"><?= $salesAvailable ? e($moneyMillions($remaining)) : '—' ?></strong></div>
            <span class="target-icon" aria-hidden="true">◎</span>
        </div>

        <div class="daily-summary">
            <div><span>تحقق روزانه</span><b id="performance-daily"><?= $salesAvailable && $totalTargetToday > 0 ? e($percentText($dailyProgress)) : '—' ?></b></div>
            <div><span>روز محاسبه‌شده</span><b id="performance-day"><?= !$salesAvailable ? 'نامشخص' : ($lastSaleDay > 0 ? e($lastSaleDay . ' از ' . $daysInMonth) : 'بدون فروش') ?></b></div>
        </div>
        <p class="unit-note">مبالغ به میلیون واحد پولی نمایش داده می‌شوند.</p>
    </section>

    <div class="people-column people-column-right">
        <?php $renderPeople($rightRows); ?>
    </div>
</section>
<?php endif; ?>

<script>
(() => {
 const cards=Array.from(document.querySelectorAll(".seller-card[data-seller-id]"));
 const panel=document.querySelector(".performance-panel"); if(!cards.length||!panel)return;
 const n=v=>Number.parseFloat(v||"0")||0;
 const fmt=v=>new Intl.NumberFormat("fa-IR",{maximumFractionDigits:1}).format(v);
 const money=v=>new Intl.NumberFormat("fa-IR",{maximumFractionDigits:0}).format(v/1000000);
 const put=(id,value)=>{const el=document.getElementById(id);if(el)el.textContent=value;};
 const render=selected=>{
  const people=selected?[selected]:cards;
  const target=people.reduce((s,x)=>s+n(x.dataset.target),0);
  const sale=people.reduce((s,x)=>s+n(x.dataset.sale),0);
  const dailyTarget=people.reduce((s,x)=>s+n(x.dataset.targetToday),0);
  const salesAvailable=people.every(x=>x.dataset.salesAvailable!=="0");
  const progress=target>0?sale/target*100:0;
  const daily=dailyTarget>0?sale/dailyTarget*100:0;
  const lastDay=Math.max(0,...people.map(x=>n(x.dataset.lastSaleDay)));
  const days=n(people[0]?.dataset.daysInMonth);
  put("performance-heading",selected?"عملکرد فروش "+selected.dataset.sellerName:"عملکرد کل فروش");
  put("performance-subtitle",selected?"تحقق هدف ماه شخص انتخاب‌شده":"تحقق هدف ماه همه اشخاص");
  put("performance-progress",salesAvailable?fmt(progress)+"٪":"—");put("performance-target",money(target));
  put("performance-sale",salesAvailable?money(sale):"—");put("performance-remaining",salesAvailable?money(Math.max(0,target-sale)):"—");
  put("performance-daily",salesAvailable&&dailyTarget>0?fmt(daily)+"٪":"—");
  put("performance-day",!salesAvailable?"نامشخص":(lastDay>0?fmt(lastDay)+" از "+fmt(days):"بدون فروش"));
  const gauge=panel.querySelector(".main-gauge");if(gauge)gauge.style.setProperty("--gauge-value",Math.max(0,Math.min(100,progress))+"%");
  cards.forEach(card=>{const active=card===selected;card.classList.toggle("is-selected",active);card.setAttribute("aria-pressed",active?"true":"false");});
 };
 cards.forEach(card=>{card.tabIndex=0;card.setAttribute("role","button");
  card.addEventListener("click",event=>{event.stopPropagation();render(card.classList.contains("is-selected")?null:card);});
  card.addEventListener("keydown",event=>{if(event.key==="Enter"||event.key===" "){event.preventDefault();render(card.classList.contains("is-selected")?null:card);}});
 });
 document.addEventListener("click",event=>{if(!event.target.closest(".seller-card"))render(null);});
 render(null);
})();
</script>
<?php layout_footer(); ?>
