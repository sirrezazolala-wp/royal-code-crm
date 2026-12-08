<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Repositories\CalendarRepository;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\ValidationException;
use RoyalCrm\Support\Validator;

final class CalendarController extends Controller
{
    public function index(): void
    {
        $year = (int) Clock::tehran(Clock::now())->format('Y');
        $this->view('calendar/index', [
            'holidays' => CalendarRepository::all(),
            'calendarYear' => $year,
        ]);
    }

    public function store(): void
    {
        $v = new Validator();
        $date = $v->line('holiday_date', post('holiday_date'), 10, true);
        $title = $v->line('title', post('title'), 120, true);
        $source = $v->line('source', post('source'), 255);
        if ($date !== null) {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                $v->fail('holiday_date', 'تاریخ باید معتبر و به قالب میلادی YYYY-MM-DD باشد.');
            }
        }
        try {
            $v->check();
            CalendarRepository::add((string) $date, (string) $title, $source, $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/calendar');
        } catch (\PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $this->failBack(new ValidationException(['holiday_date' => 'برای این تاریخ تعطیلی ثبت شده است.']), '/calendar');
            }
            throw $e;
        }
        $this->success('تعطیلی داخلی ثبت شد.');
        redirect('/calendar');
    }

    public function delete(): void
    {
        $date = post('holiday_date');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $this->failBack(new ValidationException(['holiday_date' => 'تاریخ تعطیلی معتبر نیست.']), '/calendar');
        }
        CalendarRepository::remove($date);
        $this->success('تعطیلی داخلی حذف شد.');
        redirect('/calendar');
    }
}
