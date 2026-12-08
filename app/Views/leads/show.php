<?php
use RoyalCrm\Domain\Stages;
use RoyalCrm\Services\LeadService;

$stage = (int) $lead['stage'];
$isArchived = $lead['archived_at'] !== null;
$isConverted = $stage === Stages::CONVERTED;
$canEdit = !$isArchived && !$isConverted;
$canChangeStage = $canEdit && !Stages::isClosed($stage);
$canReopen = $canEdit && in_array($stage, [Stages::NOT_SUITABLE, Stages::CANCELLED, Stages::INACTIVE], true);
$canStartProject = $canEdit && in_array($stage, [Stages::READY_FOR_CONTRACT, Stages::AWAITING_PREPAYMENT, Stages::AWAITING_PROJECT_INFO], true);
$stageOptions = array_diff_key(Stages::LABELS, array_flip([Stages::CONVERTED, Stages::PROPOSAL_SENT, $stage]));
$base = '/leads/' . $lead['id'];

$consentStatus = (string) ($lead['consent_status'] ?? (($lead['consent_contact'] ?? null) === null
    ? 'unknown'
    : ((int) $lead['consent_contact'] === 1 ? 'granted' : 'denied')));
$consentText = LeadService::CONSENT_STATUSES[$consentStatus] ?? 'نامعلوم';
$channelText = $lead['preferred_channel'] !== null ? (LeadService::CHANNELS[$lead['preferred_channel']] ?? '') : '';

$needFields = [
    'business_type' => 'نوع کسب‌وکار و محصولات',
    'orders_estimate' => 'تعداد تقریبی سفارش‌ها',
    'order_management' => 'نحوه مدیریت سفارش‌ها',
    'payment_methods' => 'نحوه دریافت وجه',
    'inventory_management' => 'نحوه مدیریت موجودی',
    'shipping_methods' => 'روش‌های ارسال',
    'current_problems' => 'مشکلات فعلی',
    'launch_goal' => 'هدف از راه‌اندازی سایت',
    'essential_needs' => 'نیازهای ضروری',
    'expectations' => 'انتظارات مشتری',
    'budget_toman' => 'بودجه احتمالی به تومان (اختیاری)',
    'final_decision_maker' => 'تصمیم‌گیرنده نهایی',
    'future_manager' => 'مسئول مدیریت آینده فروشگاه',
    'limitations' => 'محدودیت‌ها',
    'missing_info' => 'اطلاعات ناقص',
];
$singleLineNeeds = ['orders_estimate', 'budget_toman', 'final_decision_maker', 'future_manager'];
?>
<div class="page-head">
    <div>
        <h1><?= e($lead['full_name'] ?? $lead['instagram_handle'] ?? 'مشتری') ?></h1>
        <p class="muted">
            <?= e($lead['business_name'] ?? '—') ?> · <span dir="ltr"><?= $lead['mobile'] === null ? '—' : fa($lead['mobile']) ?></span>
            · <span class="badge"><?= e(Stages::label($stage)) ?></span>
            <?= $isArchived ? '<span class="badge badge-muted">بایگانی‌شده</span>' : '' ?>
        </p>
    </div>
    <div class="actions">
        <?php if ($canEdit): ?>
            <a class="btn" href="<?= e(url($base . '/edit')) ?>">ویرایش</a>
        <?php endif; ?>
        <?php if (!$isConverted): ?>
            <form method="post" action="<?= e(url($base . ($isArchived ? '/restore' : '/archive'))) ?>" class="inline">
                <?= csrf_field() ?>
                <button class="btn btn-danger" type="submit"><?= $isArchived ? 'خروج از بایگانی' : 'بایگانی' ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($overdue): ?>
    <div class="alert alert-warning">موعد اقدام بعدی این پرونده گذشته است.</div>
<?php endif; ?>

<section class="card">
    <h2>اقدام بعدی</h2>
    <?php if ($lead['next_action'] !== null): ?>
        <p><?= e($lead['next_action']) ?> — موعد: <?= fmt_datetime($lead['next_action_due_at']) ?></p>
    <?php else: ?>
        <p class="muted">اقدام بعدی تعریف نشده است.</p>
    <?php endif; ?>
    <p class="muted">مسئول: <?= e($lead['owner_name'] ?? '—') ?> · آخرین تغییر وضعیت: <?= fmt_datetime($lead['stage_changed_at']) ?></p>
    <?php if (!empty($lead['next_action_external'])): ?><p class="muted">این اقدام بیرونی نیازمند رضایت مشتری است.</p><?php endif; ?>
</section>

<section class="card">
    <h2>اطلاعات پرونده</h2>
    <dl class="details">
        <dt>نام کسب‌وکار</dt><dd><?= e($lead['business_name'] ?? '—') ?></dd>
        <dt>اینستاگرام</dt>
        <dd>
            <?php if ($lead['instagram_url'] !== null): ?>
                <a href="<?= e($lead['instagram_url']) ?>" target="_blank" rel="noopener noreferrer" dir="ltr">@<?= e($lead['instagram_handle']) ?></a>
            <?php else: ?>
                —
            <?php endif; ?>
        </dd>
        <dt>سایت</dt>
        <dd>
            <?php if ($lead['website_url'] !== null): ?>
                <a href="<?= e($lead['website_url']) ?>" target="_blank" rel="noopener noreferrer" dir="ltr"><?= e($lead['website_url']) ?></a>
            <?php else: ?>
                —
            <?php endif; ?>
        </dd>
        <dt>منبع جذب</dt><dd><?= e($lead['source'] ?? '—') ?></dd>
        <dt>روش ارتباط ترجیحی</dt><dd><?= e($channelText !== '' ? $channelText : '—') ?></dd>
        <dt>زمان مناسب ارتباط</dt><dd><?= e($lead['preferred_time'] ?? '—') ?></dd>
        <dt>رضایت برای تماس</dt><dd><?= e($consentText) ?><?php if ($lead['consent_channel'] !== null): ?> · <?= e(LeadService::CHANNELS[$lead['consent_channel']] ?? '') ?><?php endif; ?><?php if ($lead['consent_recorded_at'] !== null): ?> · <?= fmt_datetime($lead['consent_recorded_at']) ?><?php endif; ?></dd>
        <dt>تاریخ ثبت درخواست</dt><dd><?= fmt_datetime($lead['requested_at']) ?></dd>
        <dt>زمان جلسه مشاوره</dt><dd><?= fmt_datetime($lead['consultation_at']) ?></dd>
        <dt>تاریخ شروع پروژه</dt><dd><?= fmt_datetime($lead['project_started_at']) ?></dd>
    </dl>
</section>

<?php if ($canChangeStage): ?>
    <section class="card">
        <h2>تغییر وضعیت</h2>
        <form method="post" action="<?= e(url($base . '/stage')) ?>" class="form-grid">
            <?= csrf_field() ?>
            <label>وضعیت جدید
                <select name="stage" required>
                    <option value="">انتخاب کنید</option>
                    <?php foreach ($stageOptions as $id => $label): ?>
                        <option value="<?= (int) $id ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>اقدام بعدی (خالی یعنی پیشنهاد سیستم)
                <input name="next_action" maxlength="255">
            </label>
            <label><span>نوع اقدام دستی</span>
                <span><input type="checkbox" name="next_action_external" value="1"> این اقدام مستلزم تماس یا پیام به مشتری است</span>
            </label>
            <label>موعد اقدام بعدی (ساعت ایران)
                <input type="datetime-local" name="next_action_due_at" dir="ltr">
            </label>
            <label class="full">یادداشت تغییر وضعیت
                <textarea name="note" maxlength="1000"></textarea>
            </label>
            <div class="form-actions full">
                <button class="btn btn-primary" type="submit">ثبت تغییر وضعیت</button>
            </div>
        </form>
        <p class="muted">برای ثبت پیشنهاد از بخش «پیشنهادها» استفاده کنید. تبدیل به مشتری فقط از طریق «شروع پروژه» انجام می‌شود.</p>
    </section>
<?php endif; ?>

<?php if ($canReopen): ?>
    <section class="card">
        <h2>بازگشایی پرونده</h2>
        <p class="muted">با ثبت درخواست مجدد مشتری، پرونده به «درخواست جدید» برمی‌گردد.</p>
        <form method="post" action="<?= e(url($base . '/reopen')) ?>">
            <?= csrf_field() ?>
            <button class="btn btn-primary" type="submit">بازگشایی پرونده</button>
        </form>
    </section>
<?php endif; ?>

<?php if ($canStartProject): ?>
    <section class="card">
        <h2>شروع پروژه</h2>
        <p class="muted">شروع پروژه فقط پس از پذیرش پیشنهاد و تأیید همه موارد زیر ممکن است.</p>
        <ul class="checklist">
            <?php foreach (LeadService::START_CHECKS as $code => $label): ?>
                <?php $done = in_array($code, $checks, true); ?>
                <li>
                    <form method="post" action="<?= e(url($base . '/checks')) ?>" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="code" value="<?= e($code) ?>">
                        <input type="hidden" name="checked" value="<?= $done ? '0' : '1' ?>">
                        <button class="btn btn-small" type="submit"><?= $done ? 'لغو تأیید' : 'تأیید' ?></button>
                    </form>
                    <?= e($label) ?> — <span class="muted"><?= $done ? 'تأیید شده' : 'تأیید نشده' ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($checkEvents !== []): ?>
            <details><summary>تاریخچه ممیزی چک‌لیست</summary>
                <ul class="list">
                    <?php foreach ($checkEvents as $event): ?>
                        <li><?= e(LeadService::START_CHECKS[$event['check_code']] ?? $event['check_code']) ?> — <?= (int) $event['is_confirmed'] === 1 ? 'تأیید شد' : 'تأیید لغو شد' ?> · <?= e($event['actor_name'] ?? 'کاربر حذف‌شده') ?> · <?= fmt_datetime($event['occurred_at']) ?></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
        <form method="post" action="<?= e(url($base . '/start-project')) ?>" class="form-grid">
            <?= csrf_field() ?>
            <label>تاریخ واقعی شروع پروژه (ساعت ایران، خالی یعنی همین الان)
                <input type="datetime-local" name="project_started_at" dir="ltr">
            </label>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">ثبت شروع پروژه</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="card">
    <div class="page-head">
        <h2>پیشنهادها</h2>
        <?php if ($canPropose): ?>
            <a class="btn btn-primary" href="<?= e(url($base . '/proposals/new')) ?>">ساخت پیشنهاد</a>
        <?php endif; ?>
    </div>
    <?php if ($proposals === []): ?>
        <p class="muted">پیشنهادی ثبت نشده است.</p>
    <?php else: ?>
        <ul class="list">
            <?php foreach ($proposals as $proposal): ?>
                <li>
                    <a href="<?= e(url('/proposals/' . $proposal['id'])) ?>">پیشنهاد <?= fa($proposal['id']) ?></a>
                    <span class="badge"><?= e(proposal_status_label((string) $proposal['status'])) ?></span>
                    <span class="muted">آخرین نسخه: <?= fa($proposal['latest_version'] ?? 1) ?> · <?= fmt_date($proposal['created_at']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="card">
    <h2>نیازسنجی و جلسه مشاوره</h2>
    <form method="post" action="<?= e(url($base . '/needs')) ?>" class="form-grid">
        <?= csrf_field() ?>
        <?= field_error($errors, 'form') ?>
        <?php foreach ($needFields as $name => $label): ?>
            <label>
                <?= e($label) ?>
                <?php if (in_array($name, $singleLineNeeds, true)): ?>
                    <input name="<?= e($name) ?>" value="<?= old($needs, $name) ?>" maxlength="255">
                <?php else: ?>
                    <textarea name="<?= e($name) ?>"><?= old($needs, $name) ?></textarea>
                <?php endif; ?>
            </label>
        <?php endforeach; ?>
        <label>پکیج پیشنهادی
            <select name="suggested_package_code">
                <option value="">انتخاب نشده</option>
                <?php foreach ($packages as $package): ?>
                    <option value="<?= e($package['code']) ?>" <?= sel($needs, 'suggested_package_code', $package['code']) ?>>
                        <?= e($package['name']) ?> — <?= fmt_money((int) $package['price_toman']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="full">دلیل انتخاب پکیج
            <textarea name="package_reason"><?= old($needs, 'package_reason') ?></textarea>
        </label>
        <div class="form-actions full">
            <button class="btn btn-primary" type="submit">ذخیره نیازسنجی</button>
        </div>
    </form>
    <p class="muted">اطلاعات نامعلوم خالی بماند؛ سامانه مقدار ساختگی ذخیره نمی‌کند.</p>
</section>

<?php if ($consentEvents !== []): ?>
    <section class="card">
        <h2>تاریخچه رضایت</h2>
        <ul class="list">
            <?php foreach ($consentEvents as $event): ?>
                <li><?= e(LeadService::CONSENT_STATUSES[$event['consent_status']] ?? $event['consent_status']) ?><?php if ($event['consent_channel'] !== null): ?> · <?= e(LeadService::CHANNELS[$event['consent_channel']] ?? '') ?><?php endif; ?> · <?= e($event['actor_name'] ?? 'کاربر حذف‌شده') ?> · <?= fmt_datetime($event['recorded_at']) ?><?php if ($event['note'] !== null): ?><div class="muted"><?= nl2br(e($event['note'])) ?></div><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<section class="card" id="interactions">
    <h2>ثبت تعامل</h2>
    <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url($base . '/interactions')) ?>" class="form-grid">
            <?= csrf_field() ?>
            <label>نوع تعامل
                <select name="type" required>
                    <?php foreach (LeadService::INTERACTION_TYPES as $key => $label): ?>
                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>نتیجه (برای تماس، پیام، مشاوره و پیگیری)
                <select name="outcome">
                    <option value="">بدون نتیجه</option>
                    <?php foreach (LeadService::OUTCOMES as $type => $outcomes): ?>
                        <optgroup label="<?= e(LeadService::INTERACTION_TYPES[$type]) ?>">
                            <?php foreach ($outcomes as $key => $label): ?>
                                <option value="<?= e($key) ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>کانال
                <select name="channel">
                    <option value="">انتخاب نشده</option>
                    <?php foreach (LeadService::CHANNELS as $key => $label): ?>
                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>زمان وقوع (ساعت ایران، خالی یعنی همین الان)
                <input type="datetime-local" name="occurred_at" dir="ltr">
            </label>
            <label class="full">نتیجه کوتاه
                <input name="result" maxlength="255">
            </label>
            <label class="full">خلاصه مکالمه یا یادداشت
                <textarea name="summary" maxlength="4000"></textarea>
            </label>
            <label>اقدام بعدی (خالی یعنی پیشنهاد سیستم)
                <input name="next_action" maxlength="255">
            </label>
            <label><span>نوع اقدام دستی</span>
                <span><input type="checkbox" name="next_action_external" value="1"> این اقدام مستلزم تماس یا پیام به مشتری است</span>
            </label>
            <label>موعد اقدام بعدی (ساعت ایران)
                <input type="datetime-local" name="next_action_due_at" dir="ltr">
            </label>
            <div class="form-actions full">
                <button class="btn btn-primary" type="submit">ثبت تعامل</button>
            </div>
        </form>
    <?php else: ?>
        <p class="muted">این پرونده بایگانی یا تبدیل‌شده است و ثبت تعامل جدید ندارد.</p>
    <?php endif; ?>
</section>

<section class="card">
    <h2>تاریخچه تعاملات</h2>
    <?php if ($interactions === []): ?>
        <p class="muted">هنوز تعاملی ثبت نشده است.</p>
    <?php else: ?>
        <ul class="timeline">
            <?php foreach ($interactions as $item): ?>
                <li>
                    <div>
                        <strong><?= e(interaction_type_label((string) $item['type'])) ?></strong>
                        <?php if (!empty($item['outcome'])): ?>
                            <span class="badge badge-muted"><?= e(interaction_outcome_label((string) $item['outcome'])) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($item['channel'])): ?>
                            <span class="muted"><?= e(LeadService::CHANNELS[$item['channel']] ?? '') ?></span>
                        <?php endif; ?>
                        <?php if (!empty($item['proposal_version_no'])): ?>
                            <span class="badge badge-muted">نسخه پیشنهاد <?= fa($item['proposal_version_no']) ?> · تلاش <?= fa($item['proposal_attempt']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="muted"><?= fmt_datetime((string) $item['occurred_at']) ?> · <?= e($item['user_name'] ?? 'سیستم') ?></div>
                    <?php if (!empty($item['result'])): ?>
                        <div><?= e($item['result']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($item['summary'])): ?>
                        <div><?= nl2br(e($item['summary'])) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($item['next_action'])): ?>
                        <div class="muted">اقدام بعدی: <?= e($item['next_action']) ?> — <?= fmt_datetime($item['next_action_due_at']) ?></div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
