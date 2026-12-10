<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Repositories\InteractionRepository;
use RoyalCrm\Repositories\LeadRepository;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\WorkCalendar;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $now = Clock::now();
        $year = (int) Clock::tehran($now)->format('Y');
        $this->view('dashboard/index', [
            'workbench' => LeadRepository::workbench($now),
            'nowUtc' => Clock::toUtc($now),
            'counts' => LeadRepository::dashboardCounts(),
            'recent' => InteractionRepository::recent(15),
            'calendarYear' => $year,
            'officialCalendarComplete' => WorkCalendar::officialHolidaysComplete($year),
        ]);
    }
}
