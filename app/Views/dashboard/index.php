<?php
$cards = [
    ['preset' => 'active', 'label' => 'مشتریان بالقوه فعال', 'key' => 'active_count'],
    ['preset' => 'new', 'label' => 'درخواست‌های جدید', 'key' => 'new_requests'],
    ['preset' => 'consult_today', 'label' => 'مشاوره‌های امروز', 'key' => 'consult_today'],
    ['preset' => 'followup_today', 'label' => 'پیگیری‌های امروز', 'key' => 'followup_today'],
    ['preset' => 'overdue', 'label' => 'پیگیری‌های عقب‌افتاده', 'key' => 'overdue'],
    ['preset' => 'pending_proposal', 'label' => 'پیشنهادهای در انتظار تصمیم', 'key' => 'pending_proposal'],
    ['preset' => 'ready_contract', 'label' => 'مشتریان آماده قرارداد', 'key' => 'ready_contract'],
];
?>
<div class="page-head">
    <h1>میز کار فروش</h1>
    <a class="btn btn-primary" href="<?= e(url('/leads/new')) ?>">ثبت مشتری جدید</a>
</div>
<?php if (!$officialCalendarComplete): ?>
    <div class="alert alert-warning">تقویم تعطیلات رسمی سال <?= fa($calendarYear) ?> هنوز توسط منبع معتبر تکمیل نشده است؛ موعدها فقط پنجشنبه و جمعه و تعطیلات ثبت‌شده داخلی را لحاظ می‌کنند.</div>
<?php endif; ?>

<?php require __DIR__ . '/workbench.php'; ?>

<h2>نمای کلی فروش</h2>
<div class="cards">
    <?php foreach ($cards as $card): ?>
        <a class="card stat" href="<?= e(url('/leads?preset=' . $card['preset'])) ?>">
            <span class="stat-label"><?= e($card['label']) ?></span>
            <strong class="stat-value"><?= fa($counts[$card['key']] ?? 0) ?></strong>
        </a>
    <?php endforeach; ?>
</div>

<section class="card">
    <h2>آخرین تعاملات</h2>
    <?php if ($recent === []): ?>
        <p class="muted">هنوز تعاملی ثبت نشده است.</p>
    <?php else: ?>
        <ul class="list">
            <?php foreach ($recent as $item): ?>
                <li>
                    <a href="<?= e(url('/leads/' . $item['lead_id'])) ?>"><?= e($item['full_name'] ?? 'مشتری') ?></a>
                    <span class="badge"><?= e(interaction_type_label((string) $item['type'])) ?></span>
                    <?php if (!empty($item['result'])): ?>
                        <span><?= e($item['result']) ?></span>
                    <?php endif; ?>
                    <time class="muted"><?= fmt_datetime((string) $item['occurred_at']) ?></time>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
