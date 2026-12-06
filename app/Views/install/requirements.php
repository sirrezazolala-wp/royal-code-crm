<div class="alert alert-danger">
    برنامه هنوز آماده نصب نیست. موارد زیر را درست کنید و این صفحه را دوباره باز کنید.
</div>
<div class="table-wrap">
    <table class="table">
        <thead>
        <tr>
            <th>بررسی</th>
            <th>وضعیت</th>
            <th>توضیح</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($requirements as $requirement): ?>
            <tr class="<?= $requirement['ok'] ? '' : 'overdue' ?>">
                <td><?= h($requirement['label']) ?></td>
                <td><?= $requirement['ok'] ? 'برقرار' : 'برقرار نیست' ?></td>
                <td class="muted"><?= h($requirement['hint']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p><a class="btn" href="">بررسی دوباره</a></p>
