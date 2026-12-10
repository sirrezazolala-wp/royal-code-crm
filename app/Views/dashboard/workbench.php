<?php
$sections = [
    'work_due' => [
        'title' => 'اقدام‌های امروز و عقب‌افتاده',
        'empty' => 'فعلاً اقدامی برای امروز یا از روزهای قبل ندارید.',
    ],
    'ready_proposal' => [
        'title' => 'آمادهٔ پیشنهاد',
        'empty' => 'پرونده‌ای آمادهٔ پیشنهاد نیست.',
    ],
    'awaiting_prepayment' => [
        'title' => 'در انتظار پیش‌پرداخت',
        'empty' => 'پرونده‌ای منتظر پیش‌پرداخت نیست.',
    ],
];
?>
<div class="sales-workbench">
    <?php foreach ($sections as $preset => $section): ?>
        <?php $queue = $workbench[$preset]; ?>
        <section class="card sales-queue" aria-labelledby="queue-<?= e($preset) ?>">
            <header class="sales-queue-head">
                <h2 id="queue-<?= e($preset) ?>"><?= e($section['title']) ?></h2>
                <span class="badge"><?= fa($queue['total']) ?> پرونده</span>
            </header>
            <?php if ($queue['rows'] === []): ?>
                <p class="muted"><?= e($section['empty']) ?></p>
            <?php else: ?>
                <ul class="sales-queue-list">
                    <?php foreach ($queue['rows'] as $lead): ?>
                        <?php
                        $due = $lead['next_action_due_at'];
                        $overdue = $preset === 'work_due' && $due !== null && $due < $nowUtc;
                        ?>
                        <li>
                            <a class="sales-queue-lead" href="<?= e(url('/leads/' . (int) $lead['id'])) ?>">
                                <strong><?= e($lead['full_name']) ?></strong>
                                <?php if (!empty($lead['business_name'])): ?>
                                    <span class="muted"><?= e($lead['business_name']) ?></span>
                                <?php endif; ?>
                            </a>
                            <?php if ($preset === 'work_due'): ?>
                                <span><?= e($lead['next_action']) ?></span>
                                <span class="<?= $overdue ? 'sales-overdue' : 'muted' ?>">
                                    <?= $overdue ? 'عقب‌افتاده' : 'امروز' ?> · <?= e(fmt_datetime($due)) ?>
                                </span>
                            <?php elseif ($preset === 'ready_proposal' && $lead['consent_status'] !== 'granted'): ?>
                                <span class="muted">تهیهٔ داخلی؛ بدون مجوز تماس</span>
                            <?php elseif ($preset === 'awaiting_prepayment'): ?>
                                <span class="muted">در انتظار از <?= e(fmt_date($lead['stage_changed_at'])) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <a class="btn btn-small" href="<?= e(url('/leads?preset=' . $preset)) ?>">
                    دیدن همهٔ <?= e($section['title']) ?>
                </a>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
