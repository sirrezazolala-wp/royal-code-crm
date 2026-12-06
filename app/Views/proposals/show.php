<?php
$status = (string) $proposal['status'];
$isOpen = in_array($status, ['draft', 'sent'], true);
$latestIssued = $latest !== null && $latest['issued_at'] !== null;
$proposalUrl = '/proposals/' . $proposal['id'];
?>
<div class="page-head">
    <div>
        <h1>پیشنهاد همکاری</h1>
        <p class="muted">
            <a href="<?= e(url('/leads/' . $lead['id'])) ?>">پرونده <?= e($lead['full_name']) ?></a>
            · <span class="badge"><?= e(proposal_status_label($status)) ?></span>
        </p>
    </div>
    <div class="actions">
        <?php if ($isOpen): ?>
            <a class="btn" href="<?= e(url($proposalUrl . '/edit')) ?>">ویرایش</a>
        <?php endif; ?>
        <?php if ($latest !== null): ?>
            <a class="btn" href="<?= e(url($proposalUrl . '/print')) ?>" target="_blank" rel="noopener">نمایش برای مشتری و چاپ</a>
        <?php endif; ?>
        <?php if ($isOpen && !$latestIssued): ?>
            <form method="post" action="<?= e(url($proposalUrl . '/send')) ?>" class="inline">
                <?= csrf_field() ?>
                <button class="btn btn-primary" type="submit">ثبت ارسال به مشتری</button>
            </form>
        <?php endif; ?>
        <?php if ($status === 'sent' && $latestIssued && !$expired): ?>
            <form method="post" action="<?= e(url($proposalUrl . '/accept')) ?>" class="inline">
                <?= csrf_field() ?>
                <button class="btn btn-primary" type="submit">مشتری پذیرفت</button>
            </form>
            <form method="post" action="<?= e(url($proposalUrl . '/reject')) ?>" class="inline">
                <?= csrf_field() ?>
                <button class="btn btn-danger" type="submit">مشتری نپذیرفت</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($expired): ?>
    <div class="alert alert-warning">اعتبار آخرین نسخه این پیشنهاد به پایان رسیده است. برای ادامه، یک نسخه جدید با قیمت روز صادر کنید.</div>
<?php endif; ?>

<?php if ($latest !== null): ?>
    <section class="card">
        <h2>نسخه <?= fa($latest['version_no']) ?> — <?= e($latest['package_name']) ?></h2>
        <dl class="details">
            <dt>قیمت نهایی</dt><dd><?= fmt_money((int) $latest['price_toman']) ?> (شامل ارزش افزوده)</dd>
            <dt>مدت تحویل</dt><dd><?= fa($latest['delivery_working_days']) ?> روز کاری</dd>
            <dt>شرایط پرداخت</dt><dd><?= e($latest['payment_terms']) ?></dd>
            <dt>تاریخ صدور</dt><dd><?= $latestIssued ? fmt_datetime($latest['issued_at']) : 'صادر نشده (پیش‌نویس)' ?></dd>
            <dt>تاریخ انقضا</dt><dd><?= $latestIssued ? fmt_datetime($latest['valid_until']) : '—' ?></dd>
        </dl>

        <h3>خلاصه مسئله و اهداف</h3>
        <p><?= nl2br(e((string) $latest['problem_summary'])) ?></p>
        <p><?= nl2br(e((string) $latest['goals'])) ?></p>

        <h3>دلیل انتخاب</h3>
        <p><?= nl2br(e((string) $latest['package_reason'])) ?></p>

        <h3>امکانات و تعهدات</h3>
        <ul><?php foreach (text_lines($latest['inclusions']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>

        <h3>موارد خارج از محدوده</h3>
        <ul><?php foreach (text_lines($latest['exclusions']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>

        <h3>وابستگی‌ها و پیش‌نیازها</h3>
        <ul><?php foreach (text_lines($latest['dependencies']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>

        <h3>یادداشت داخلی (محرمانه، فقط برای کارشناسان)</h3>
        <p class="muted"><?= nl2br(e((string) $latest['internal_note'])) ?></p>
    </section>
<?php endif; ?>

<section class="card">
    <h2>نسخه‌ها</h2>
    <ul class="list">
        <?php foreach ($versions as $version): ?>
            <li>
                <strong>نسخه <?= fa($version['version_no']) ?></strong>
                <span><?= e($version['package_name']) ?> — <?= fmt_money((int) $version['price_toman']) ?></span>
                <span class="badge"><?= $version['issued_at'] === null ? 'پیش‌نویس' : 'صادرشده ' . fmt_date((string) $version['issued_at']) ?></span>
                <a href="<?= e(url($proposalUrl . '/print?version=' . $version['version_no'])) ?>" target="_blank" rel="noopener">نمایش</a>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
