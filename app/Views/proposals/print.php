<div class="print-actions no-print">
    <button id="print-btn" class="btn btn-primary" type="button">چاپ یا ذخیره PDF</button>
</div>

<article class="proposal-doc">
    <header class="doc-head">
        <h1>پیشنهاد همکاری</h1>
        <p>رویال‌کد — طراحی و راه‌اندازی فروشگاه اینترنتی</p>
    </header>

    <?php if ($version['issued_at'] === null): ?>
        <p class="notice no-print">این نسخه هنوز صادر نشده است و پیش‌نویس داخلی است.</p>
    <?php endif; ?>

    <dl class="details">
        <dt>مشتری</dt><dd><?= e($version['customer_name'] ?? '—') ?></dd>
        <dt>نام کسب‌وکار</dt><dd><?= e($version['business_name'] ?? '—') ?></dd>
        <dt>شماره موبایل</dt><dd dir="ltr"><?= $version['mobile'] === null ? '—' : fa($version['mobile']) ?></dd>
        <dt>تاریخ صدور</dt><dd><?= $version['issued_at'] === null ? '—' : fmt_date((string) $version['issued_at']) ?></dd>
        <dt>تاریخ انقضا</dt>
        <dd>
            <?= $version['valid_until'] === null ? '—' : fmt_date((string) $version['valid_until']) ?>
            <?= $expired ? ' (منقضی شده)' : '' ?>
        </dd>
    </dl>

    <h2>خلاصه مسئله و اهداف</h2>
    <p><?= nl2br(e((string) $version['problem_summary'])) ?></p>
    <p><?= nl2br(e((string) $version['goals'])) ?></p>

    <h2>پکیج پیشنهادی: <?= e($version['package_name']) ?></h2>
    <dl class="details">
        <dt>قیمت نهایی</dt><dd><?= fmt_money((int) $version['price_toman']) ?> (شامل ارزش افزوده)</dd>
        <dt>مدت تحویل</dt><dd><?= fa($version['delivery_working_days']) ?> روز کاری</dd>
        <dt>شرایط پرداخت</dt><dd><?= e($version['payment_terms']) ?></dd>
    </dl>

    <h2>دلیل انتخاب</h2>
    <p><?= nl2br(e((string) $version['package_reason'])) ?></p>

    <h2>امکانات و تعهدات</h2>
    <ul><?php foreach (text_lines($version['inclusions']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>

    <h2>موارد خارج از محدوده</h2>
    <ul><?php foreach (text_lines($version['exclusions']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>

    <h2>وابستگی‌ها و پیش‌نیازها</h2>
    <ul><?php foreach (text_lines($version['dependencies']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
</article>

<script src="<?= e(asset('/assets/print.js')) ?>"></script>
