<?php

declare(strict_types=1);

// تنها نقطه ورود. دامنه یا زیردامنه باید به پوشه public اشاره کند.
require __DIR__ . '/../app/bootstrap.php';

RoyalCrm\Core\Session::start();

require __DIR__ . '/../app/routes.php';
