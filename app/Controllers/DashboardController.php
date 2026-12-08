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
        $year = (int) Clock::tehran(Clock::now())->format('Y');
        $this->view('dashboard/index', [
            'counts' => LeadRepository::dashboardCounts(),
            'recent' => InteractionRepository::recent(15),
            'calendarYear' => $year,
            'officialCalendarComplete' => WorkCalendar::officialHolidaysComplete($year),
        ]);
    }
}
