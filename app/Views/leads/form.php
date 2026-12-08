<?php
use RoyalCrm\Services\LeadService;

$isEdit = $mode === 'edit';
$action = $isEdit ? url('/leads/' . $lead['id']) : url('/leads');
?>
<div class="page-head">
    <h1><?= $isEdit ? 'ویرایش پرونده' : 'ثبت سریع مشتری' ?></h1>
</div>

<?php if ($duplicates !== []): ?>
    <div class="alert alert-warning">
        <strong>پرونده‌های مشابه پیدا شد.</strong>
        <p>شماره موبایل یا پیج اینستاگرام این مشتری در پرونده‌های زیر هم ثبت شده است. پرونده‌ها به‌صورت خودکار ادغام نمی‌شوند.</p>
        <ul>
            <?php foreach ($duplicates as $dup): ?>
                <li>
                    <a href="<?= e(url('/leads/' . $dup['id'])) ?>"><?= e($dup['full_name']) ?></a>
                    — <?= e($dup['business_name'] ?? '—') ?>
                    — <span dir="ltr"><?= fa($dup['mobile']) ?></span>
                    <?= $dup['archived_at'] !== null ? ' (بایگانی‌شده)' : '' ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (!$isEdit): ?>
            <p class="actions">
                <button class="btn" type="submit" form="lead-form" name="confirm_duplicate" value="1">ثبت با وجود تکراری</button>
            </p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<section class="card">
    <form id="lead-form" method="post" action="<?= e($action) ?>" class="form-grid">
        <?= csrf_field() ?>
        <?= field_error($errors, 'form') ?>

        <label>نام و نام خانوادگی *
            <input name="full_name" value="<?= old($form, 'full_name') ?>" required maxlength="120">
            <?= field_error($errors, 'full_name') ?>
        </label>
        <label>شماره موبایل (در صورت نداشتن، پیج اینستاگرام را وارد کنید)
            <input name="mobile" value="<?= old($form, 'mobile') ?>" maxlength="20" dir="ltr" inputmode="tel" placeholder="09121234567">
            <?= field_error($errors, 'mobile') ?>
        </label>
        <label>نام کسب‌وکار
            <input name="business_name" value="<?= old($form, 'business_name') ?>" maxlength="160">
            <?= field_error($errors, 'business_name') ?>
        </label>
        <label>پیج اینستاگرام (نام کاربری یا نشانی)
            <input name="instagram_handle" value="<?= old($form, 'instagram_handle') ?>" maxlength="200" dir="ltr">
            <?= field_error($errors, 'instagram_handle') ?>
        </label>
        <label>نشانی سایت (اختیاری)
            <input name="website_url" value="<?= old($form, 'website_url') ?>" maxlength="255" dir="ltr">
            <?= field_error($errors, 'website_url') ?>
        </label>
        <label>منبع جذب
            <input name="source" value="<?= old($form, 'source') ?>" maxlength="80">
            <?= field_error($errors, 'source') ?>
        </label>
        <label>روش ارتباط ترجیحی
            <select name="preferred_channel">
                <option value="">انتخاب نشده</option>
                <?php foreach (LeadService::CHANNELS as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= sel($form, 'preferred_channel', $key) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'preferred_channel') ?>
        </label>
        <label>زمان مناسب ارتباط
            <input name="preferred_time" value="<?= old($form, 'preferred_time') ?>" maxlength="120">
            <?= field_error($errors, 'preferred_time') ?>
        </label>
        <label>وضعیت رضایت برای تماس و پیگیری
            <select name="consent_status">
                <?php foreach (LeadService::CONSENT_STATUSES as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= sel($form, 'consent_status', $key) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'consent_status') ?>
        </label>
        <label>کانال ثبت رضایت
            <select name="consent_channel">
                <option value="">ثبت نشده</option>
                <?php foreach (LeadService::CHANNELS as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= sel($form, 'consent_channel', $key) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'consent_channel') ?>
        </label>
        <label class="full">توضیح یا مستند ثبت رضایت
            <textarea name="consent_note" maxlength="1000"><?= old($form, 'consent_note') ?></textarea>
            <?= field_error($errors, 'consent_note') ?>
        </label>
        <label>تاریخ ثبت درخواست (ساعت ایران، خالی یعنی همین الان)
            <input type="datetime-local" name="requested_at" value="<?= old($form, 'requested_at') ?>" dir="ltr">
            <?= field_error($errors, 'requested_at') ?>
        </label>
        <label>مسئول پرونده *
            <select name="owner_id" required>
                <?php foreach ($owners as $owner): ?>
                    <option value="<?= (int) $owner['id'] ?>" <?= sel($form, 'owner_id', (string) $owner['id']) ?>><?= e($owner['display_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'owner_id') ?>
        </label>
        <label>زمان جلسه مشاوره (ساعت ایران)
            <input type="datetime-local" name="consultation_at" value="<?= old($form, 'consultation_at') ?>" dir="ltr">
            <?= field_error($errors, 'consultation_at') ?>
        </label>

        <div class="form-actions full">
            <button class="btn btn-primary" type="submit">ذخیره</button>
            <a href="<?= e($isEdit ? url('/leads/' . $lead['id']) : url('/leads')) ?>">انصراف</a>
        </div>
    </form>
</section>
