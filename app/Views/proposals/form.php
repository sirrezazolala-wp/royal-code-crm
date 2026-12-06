<?php
$isEdit = $mode === 'edit';
$action = $isEdit ? url('/proposals/' . $proposal['id']) : url('/leads/' . $lead['id'] . '/proposals');
?>
<div class="page-head">
    <div>
        <h1><?= $isEdit ? 'ویرایش پیشنهاد' : 'پیشنهاد همکاری جدید' ?></h1>
        <p class="muted">مشتری: <?= e($lead['full_name']) ?> · <?= e($lead['business_name'] ?? '—') ?></p>
    </div>
    <a href="<?= e(url('/leads/' . $lead['id'])) ?>">بازگشت به پرونده</a>
</div>

<section class="card">
    <?php if ($isEdit): ?>
        <p class="notice">اگر نسخه فعلی ارسال شده باشد، ذخیره، یک نسخه جدید می‌سازد و نسخه قبلی تغییر نمی‌کند. قیمت و تعهدات از پکیج انتخابی و تعرفه فعلی خوانده می‌شود.</p>
    <?php else: ?>
        <p class="notice">قیمت و تعهدات از پکیج انتخابی و تعرفه فعلی خوانده و در این نسخه ذخیره می‌شود. تغییر بعدی تعرفه، این پیشنهاد را تغییر نمی‌دهد.</p>
    <?php endif; ?>

    <form method="post" action="<?= e($action) ?>" class="form-grid" style="margin-top:12px">
        <?= csrf_field() ?>
        <?= field_error($errors, 'form') ?>

        <label class="full">پکیج *
            <select name="package_code" required>
                <option value="">انتخاب پکیج</option>
                <?php foreach ($packages as $package): ?>
                    <option value="<?= e($package['code']) ?>" <?= sel($form, 'package_code', $package['code']) ?>>
                        <?= e($package['name']) ?> — <?= fmt_money((int) $package['price_toman']) ?> — <?= fa($package['delivery_working_days']) ?> روز کاری
                    </option>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'package_code') ?>
        </label>
        <label class="full">خلاصه مسئله مشتری
            <textarea name="problem_summary"><?= old($form, 'problem_summary') ?></textarea>
            <?= field_error($errors, 'problem_summary') ?>
        </label>
        <label class="full">اهداف
            <textarea name="goals"><?= old($form, 'goals') ?></textarea>
            <?= field_error($errors, 'goals') ?>
        </label>
        <label class="full">دلیل انتخاب این پکیج
            <textarea name="package_reason"><?= old($form, 'package_reason') ?></textarea>
            <?= field_error($errors, 'package_reason') ?>
        </label>
        <label class="full">یادداشت داخلی (محرمانه؛ در خروجی مشتری نمایش داده نمی‌شود)
            <textarea name="internal_note"><?= old($form, 'internal_note') ?></textarea>
            <?= field_error($errors, 'internal_note') ?>
        </label>
        <div class="form-actions full">
            <button class="btn btn-primary" type="submit">ذخیره</button>
        </div>
    </form>
</section>
