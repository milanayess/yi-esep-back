<?php

namespace Database\Seeders;

use App\Models\News;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class NewsSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@myresource.local')->first();

        $newsItems = [
            [
                'title' => 'Открыты кабинеты жильца, сотрудника и администратора',
                'excerpt' => 'Теперь в системе отдельно работают жильцы, сотрудники управляющей компании и администратор.',
                'body' => 'В системе доступны отдельные роли. Жилец видит собственную квартиру, сотрудник контролирует расходы по квартирам, администратор управляет тарифами, жильцами и новостями.',
                'published_at' => CarbonImmutable::now()->subDays(10),
                'is_pinned' => true,
                'is_active' => true,
            ],
            [
                'title' => 'Обновлены тарифы на коммунальные услуги',
                'excerpt' => 'Администратор внёс актуальные тарифы по основным ресурсам дома.',
                'body' => 'В разделе тарифов доступны ставки по холодной и горячей воде, электричеству, газу и отоплению. На их основе автоматически рассчитывается сумма за месяц.',
                'published_at' => CarbonImmutable::now()->subDays(5),
                'is_pinned' => false,
                'is_active' => true,
            ],
            [
                'title' => 'Добавлена загрузка файлов с показаниями',
                'excerpt' => 'Жильцы и администратор могут прикреплять файлы для последующей проверки и обработки.',
                'body' => 'В интерфейсе появилась загрузка файлов с показаниями и подтверждающими документами. Система принимает таблицы и изображения для дальнейшей обработки.',
                'published_at' => CarbonImmutable::now()->subDays(2),
                'is_pinned' => false,
                'is_active' => true,
            ],
            [
                'title' => 'Памятка по начислениям и отопительному сезону',
                'excerpt' => 'В приложении добавлено пояснение по расчётам воды, электричества, газа и отопления.',
                'body' => 'Отопление в демонстрационной модели начисляется только в отопительный период. В апреле–сентябре начисление по отоплению равно нулю, даже если тариф указан в справочнике.',
                'published_at' => CarbonImmutable::now()->subDay(),
                'is_pinned' => true,
                'is_active' => true,
            ],
        ];

        foreach ($newsItems as $item) {
            News::updateOrCreate(
                ['title' => $item['title']],
                array_merge($item, [
                    'created_by' => $admin?->id,
                ]),
            );
        }
    }
}
