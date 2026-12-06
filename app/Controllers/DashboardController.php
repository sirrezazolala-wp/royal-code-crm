<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Repositories\InteractionRepository;
use RoyalCrm\Repositories\LeadRepository;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $this->view('dashboard/index', [
            'counts' => LeadRepository::dashboardCounts(),
            'recent' => InteractionRepository::recent(15),
        ]);
    }
}
