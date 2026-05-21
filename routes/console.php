<?php

use App\Services\DailySimulationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('simulator:daily {--date=} {--force}', function (): int {
    $date = $this->option('date') ?: null;
    $force = (bool) $this->option('force');

    $result = app(DailySimulationService::class)->ensureCurrentData($date, $force);

    $this->info('Ежедневный эмулятор показаний выполнен.');
    $this->line('Дата: ' . $result['date']);
    $this->line('Активных квартир: ' . $result['active_residents']);
    $this->line('Квартир с данными за дату: ' . $result['residents_with_today_data']);
    $this->line('Записей на дату: ' . $result['today_records']);
    $this->line('Новых записей создано: ' . $result['records_created']);

    return 0;
})->purpose('Create missing simulated meter readings for the current day.');

Schedule::command('simulator:daily --force')
    ->dailyAt('00:05')
    ->timezone(config('app.timezone'));
