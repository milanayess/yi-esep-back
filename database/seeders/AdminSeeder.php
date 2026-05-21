<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@myresource.local'],
            [
                'name' => 'Нурлан Токтосунов',
                'password' => Hash::make('Admin-2026'),
                'role' => 'admin',
                'apartment_number' => null,
                'account_number' => 'ADM-001',
                'address' => null,
                'floor' => null,
                'area_m2' => null,
                'residents_count' => null,
                'phone' => '+996700000001',
                'registration_status' => 'approved',
                'receipt_code' => null,
                'phone_verified_at' => now(),
                'is_active' => true,
            ],
        );

        // Оставляем старый тестовый email как неактивный, чтобы при повторном сидировании не было дублей.
        User::query()
            ->where('email', 'admin@energohouse.local')
            ->update(['is_active' => false]);

        $employees = [
            [
                'name' => 'Айдана Бекбаева',
                'email' => 'employee1@myresource.local',
                'password' => 'Employee-01',
                'phone' => '+996700000101',
                'account_number' => 'EMP-001',
            ],
            [
                'name' => 'Эрмек Осмонов',
                'email' => 'employee2@myresource.local',
                'password' => 'Employee-02',
                'phone' => '+996700000102',
                'account_number' => 'EMP-002',
            ],
            [
                'name' => 'Гульзат Сатыбалдиева',
                'email' => 'employee3@myresource.local',
                'password' => 'Employee-03',
                'phone' => '+996700000103',
                'account_number' => 'EMP-003',
            ],
        ];

        foreach ($employees as $employee) {
            User::updateOrCreate(
                ['email' => $employee['email']],
                [
                    'name' => $employee['name'],
                    'password' => Hash::make($employee['password']),
                    'role' => 'employee',
                    'apartment_number' => null,
                    'account_number' => $employee['account_number'],
                    'address' => 'г. Бишкек, управляющая компания',
                    'floor' => null,
                    'area_m2' => null,
                    'residents_count' => null,
                    'phone' => $employee['phone'],
                    'registration_status' => 'approved',
                    'receipt_code' => null,
                    'phone_verified_at' => now(),
                    'is_active' => true,
                ],
            );
        }

        $residents = [
            ['Айбек Иманов', 'resident01@myresource.local', 'Resident-01', '1', 1, 38.40, 1, '+996700000201'],
            ['Мария Соколова', 'resident02@myresource.local', 'Resident-02', '2', 1, 45.20, 2, '+996700000002'],
            ['Данияр Абдраев', 'resident03@myresource.local', 'Resident-03', '3', 1, 52.00, 3, '+996700000003'],
            ['Алина Муратова', 'resident04@myresource.local', 'Resident-04', '4', 2, 60.50, 4, '+996700000004'],
            ['Бакыт Султанов', 'resident05@myresource.local', 'Resident-05', '5', 2, 71.30, 5, '+996700000005'],
            ['Жылдыз Омурова', 'resident06@myresource.local', 'Resident-06', '6', 2, 42.80, 2, '+996700000006'],
            ['Руслан Кадыров', 'resident07@myresource.local', 'Resident-07', '7', 3, 55.10, 3, '+996700000007'],
            ['Асел Нурбекова', 'resident08@myresource.local', 'Resident-08', '8', 3, 68.90, 4, '+996700000008'],
            ['Темирлан Акматов', 'resident09@myresource.local', 'Resident-09', '9', 3, 47.60, 2, '+996700000009'],
            ['Салтанат Жээнбекова', 'resident10@myresource.local', 'Resident-10', '10', 4, 82.20, 5, '+996700000010'],
            ['Каныбек Токобаев', 'resident11@myresource.local', 'Resident-11', '11', 4, 36.90, 1, '+996700000011'],
            ['Мээрим Асанова', 'resident12@myresource.local', 'Resident-12', '12', 4, 54.30, 3, '+996700000012'],
            ['Олег Петров', 'resident13@myresource.local', 'Resident-13', '13', 5, 63.00, 3, '+996700000013'],
            ['Назгуль Тилекова', 'resident14@myresource.local', 'Resident-14', '14', 5, 78.40, 4, '+996700000014'],
            ['Самат Исаков', 'resident15@myresource.local', 'Resident-15', '15', 5, 49.50, 2, '+996700000015'],
            ['Елена Ким', 'resident16@myresource.local', 'Resident-16', '16', 6, 57.80, 3, '+996700000016'],
            ['Нурия Мамбетова', 'resident17@myresource.local', 'Resident-17', '17', 6, 66.20, 4, '+996700000017'],
            ['Азиз Байматов', 'resident18@myresource.local', 'Resident-18', '18', 6, 73.10, 5, '+996700000018'],
            ['Виктория Цой', 'resident19@myresource.local', 'Resident-19', '19', 7, 41.40, 2, '+996700000019'],
            ['Тилек Сариев', 'resident20@myresource.local', 'Resident-20', '20', 7, 88.60, 5, '+996700000020'],
        ];

        foreach ($residents as [$name, $email, $password, $apartment, $floor, $area, $people, $phone]) {
            $accountNumber = 'MR-' . str_pad((string) $apartment, 5, '0', STR_PAD_LEFT);
            $address = 'г. Бишкек, Ленинский район, ул. Токтогула, дом 15, кв. ' . $apartment;
            User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make($password),
                    'role' => 'resident',
                    'apartment_number' => $apartment,
                    'account_number' => $accountNumber,
                    'address' => $address,
                    'floor' => $floor,
                    'area_m2' => $area,
                    'residents_count' => $people,
                    'phone' => $phone,
                    'registration_status' => 'approved',
                    'receipt_code' => substr($accountNumber, -4),
                    'phone_verified_at' => now(),
                    'is_active' => true,
                ],
            );
        }
    }
}
