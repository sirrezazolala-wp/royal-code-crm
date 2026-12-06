<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= h($title) ?></title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: Tahoma, "Segoe UI", system-ui, sans-serif;
            font-size: 15px;
            line-height: 1.7;
            color: #1f2328;
            background: #f5f6f8;
        }
        main { max-width: 760px; margin: 0 auto; padding: 20px 16px 48px; }
        h1 { font-size: 22px; margin: 4px 0 16px; }
        h2 { font-size: 17px; margin: 20px 0 8px; }
        code { direction: ltr; display: inline-block; background: #eef0f3; padding: 0 4px; border-radius: 4px; }
        .muted { color: #6b7280; font-size: 14px; }
        .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 16px; margin-bottom: 16px; }
        .stack { display: flex; flex-direction: column; gap: 12px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px 16px; }
        .form-grid .full { grid-column: 1 / -1; }
        label { display: flex; flex-direction: column; gap: 4px; font-size: 14px; color: #374151; }
        label.check { flex-direction: row; align-items: center; gap: 6px; }
        label.check input { width: auto; }
        input {
            font: inherit;
            padding: 7px 10px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            background: #fff;
            width: 100%;
        }
        details { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px 14px; }
        summary { cursor: pointer; color: #374151; }
        .form-actions { display: flex; gap: 8px; align-items: center; }
        .btn {
            display: inline-block;
            border: 1px solid #d1d5db;
            background: #fff;
            color: #111827;
            border-radius: 8px;
            padding: 8px 16px;
            font: inherit;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-primary { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        .btn[disabled] { opacity: .5; cursor: not-allowed; }
        .alert { border-radius: 8px; padding: 10px 14px; margin-bottom: 12px; }
        .alert-danger { background: #fef2f2; border: 1px solid #fca5a5; }
        .alert-warning { background: #fffbeb; border: 1px solid #fcd34d; }
        .notice { background: #f3f4f6; border-radius: 8px; padding: 8px 12px; margin: 8px 0; }
        .error { color: #b91c1c; font-size: 13px; }
        .table { width: 100%; border-collapse: collapse; font-size: 14px; background: #fff; }
        .table th, .table td { text-align: start; padding: 8px; border-bottom: 1px solid #eef0f3; }
        .table th { color: #6b7280; font-weight: 600; }
        .table tr.overdue td { background: #fef2f2; }
    </style>
</head>
<body>
<main>
    <p class="muted" style="margin:0">CRM رویال‌کد — نصب</p>
    <h1><?= h($title) ?></h1>
    <?= $content ?>
</main>
</body>
</html>
