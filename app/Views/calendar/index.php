<div class="page-head">
    <h1>تعطیلات داخلی</h1>
</div>

<div class="alert alert-warning">تعطیلات رسمی سال <?= fa($calendarYear) ?> از منبع رسمی تأیید نشده‌اند؛ سامانه آن‌ها را حدس نمی‌زند. تعطیلات ثبت‌شده در این صفحه تعطیلی داخلی مجموعه هستند.</div>

<section class="card">
    <h2>ثبت تعطیلی داخلی</h2>
    <form method="post" action="<?= e(url('/calendar')) ?>" class="form-grid">
        <?= csrf_field() ?>
        <label>تاریخ (میلادی)
            <input type="date" name="holiday_date" required>
        </label>
        <label>عنوان
            <input name="title" maxlength="120" required>
        </label>
        <label class="full">مرجع یا توضیح (اختیاری)
            <input name="source" maxlength="255">
        </label>
        <div class="form-actions full"><button class="btn btn-primary" type="submit">ثبت تعطیلی</button></div>
    </form>
</section>

<section class="card">
    <h2>تعطیلی‌های ثبت‌شده</h2>
    <?php if ($holidays === []): ?>
        <p class="muted">تعطیلی داخلی ثبت نشده است.</p>
    <?php else: ?>
        <ul class="list">
            <?php foreach ($holidays as $holiday): ?>
                <li>
                    <span dir="ltr"><?= e($holiday['holiday_date']) ?></span> — <?= e($holiday['title']) ?>
                    <?php if ($holiday['source'] !== null): ?><span class="muted">(<?= e($holiday['source']) ?>)</span><?php endif; ?>
                    <form method="post" action="<?= e(url('/calendar/delete')) ?>" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="holiday_date" value="<?= e($holiday['holiday_date']) ?>">
                        <button class="btn btn-small btn-danger" type="submit">حذف</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
