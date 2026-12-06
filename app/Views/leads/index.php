<?php
use RoyalCrm\Domain\Stages;
use RoyalCrm\Repositories\LeadRepository;

$query = array_filter([
    'q' => $filters['q'],
    'preset' => $filters['preset'],
    'stage' => $filters['stage'],
    'owner' => $filters['owner'],
    'archived' => $filters['archived'] ? '1' : null,
], static fn (mixed $value): bool => $value !== null && $value !== '');
$pageUrl = static fn (int $page): string => url('/leads?' . http_build_query($query + ['page' => $page]));
?>
<div class="page-head">
    <h1>مشتریان</h1>
    <div class="actions">
        <span class="muted">تعداد: <?= fa($result['total']) ?></span>
        <a class="btn btn-primary" href="<?= e(url('/leads/new')) ?>">ثبت مشتری جدید</a>
    </div>
</div>

<form method="get" action="<?= e(url('/leads')) ?>" class="card filters">
    <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="نام، کسب‌وکار، موبایل یا اینستاگرام">
    <select name="preset">
        <?php foreach (LeadRepository::PRESETS as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= $filters['preset'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="stage">
        <option value="">همه مراحل</option>
        <?php foreach (Stages::LABELS as $id => $label): ?>
            <option value="<?= (int) $id ?>" <?= $filters['stage'] === $id ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="owner">
        <option value="">همه مسئولان</option>
        <?php foreach ($owners as $owner): ?>
            <option value="<?= (int) $owner['id'] ?>" <?= $filters['owner'] === (int) $owner['id'] ? 'selected' : '' ?>><?= e($owner['display_name']) ?></option>
        <?php endforeach; ?>
    </select>
    <label class="check"><input type="checkbox" name="archived" value="1" <?= $filters['archived'] ? 'checked' : '' ?>> بایگانی‌شده‌ها</label>
    <button class="btn" type="submit">اعمال</button>
</form>

<section class="card">
    <?php if ($result['rows'] === []): ?>
        <p class="muted">پرونده‌ای با این مشخصات پیدا نشد.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>نام</th>
                    <th>کسب‌وکار</th>
                    <th>موبایل</th>
                    <th>مرحله</th>
                    <th>مسئول</th>
                    <th>اقدام بعدی</th>
                    <th>موعد</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($result['rows'] as $row): ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/leads/' . $row['id'])) ?>"><?= e($row['full_name']) ?></a>
                            <?php if ($row['archived_at'] !== null): ?>
                                <span class="badge badge-muted">بایگانی</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($row['business_name'] ?? '—') ?></td>
                        <td dir="ltr"><?= fa($row['mobile']) ?></td>
                        <td><?= e(Stages::label((int) $row['stage'])) ?></td>
                        <td><?= e($row['owner_name'] ?? '—') ?></td>
                        <td><?= e($row['next_action'] ?? '—') ?></td>
                        <td><?= fmt_datetime($row['next_action_due_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($result['pages'] > 1): ?>
    <nav class="pager">
        <?php if ($result['page'] > 1): ?>
            <a href="<?= e($pageUrl($result['page'] - 1)) ?>">قبلی</a>
        <?php endif; ?>
        <span>صفحه <?= fa($result['page']) ?> از <?= fa($result['pages']) ?></span>
        <?php if ($result['page'] < $result['pages']): ?>
            <a href="<?= e($pageUrl($result['page'] + 1)) ?>">بعدی</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
