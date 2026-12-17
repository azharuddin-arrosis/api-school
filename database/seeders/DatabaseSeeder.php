<?php

namespace Database\Seeders;

use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RbacSeeder::class);
        $this->call(MenuSeeder::class);

        $faker = Faker::create('id_ID');
        $now = now()->toDateTimeString();

        // 0. Profil Instansi (sumber nama institusi di header/sidebar)
        $this->call(InstitutionProfileSeeder::class);
        $this->call(PpdbRequirementTemplateSeeder::class);

        // 1. Super Admin
        DB::table('users')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Super Admin',
            'email' => 'admin@sekolah.id',
            'password' => Hash::make('password'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 2. Units (5: TK, SD, SMP, SMA, SMK) + Unit Configs + Academic Years
        $unitDefs = [
            ['code' => 'TK-01', 'name' => 'TK Islam Terpadu', 'level_type' => 'TK', 'attendance' => 'DAILY', 'bk' => 'false'],
            ['code' => 'SD-01', 'name' => 'SD Islam Terpadu', 'level_type' => 'SD', 'attendance' => 'DAILY', 'bk' => 'false'],
            ['code' => 'SMP-01', 'name' => 'SMP Islam Terpadu', 'level_type' => 'SMP', 'attendance' => 'PER_SUBJECT', 'bk' => 'true'],
            ['code' => 'SMA-01', 'name' => 'SMA Islam Terpadu', 'level_type' => 'SMA', 'attendance' => 'PER_SUBJECT', 'bk' => 'true'],
            ['code' => 'SMK-01', 'name' => 'SMK Islam Terpadu', 'level_type' => 'SMK', 'attendance' => 'PER_SUBJECT', 'bk' => 'true'],
        ];

        $unitIds = [];
        $academicYearIds = [];
        $unitConfigs = [];
        $academicYears = [];
        $ppdbWaves = [];
        $waveIds = [];

        foreach ($unitDefs as $u) {
            $unitId = (string) Str::uuid();
            $unitIds[] = $unitId;

            DB::table('units')->insert([
                'id' => $unitId,
                'code' => $u['code'],
                'name' => $u['name'],
                'level_type' => $u['level_type'],
                'principal_name' => $faker->name(),
                'npsn' => ['TK' => '20100001', 'SD' => '20100002', 'SMP' => '20100003', 'SMA' => '20100004', 'SMK' => '20100005'][$u['level_type']],
                'sk_operasional_number' => 'SK/'.$u['level_type'].'/2020/001',
                'sk_operasional_date' => '2020-01-15',
                'accreditation' => $u['level_type'] === 'SMK' ? 'B' : 'A',
                'penyelenggara' => 'Yayasan Belajar Bareng',
                'address' => 'Jl. Pendidikan No. 1, Jakarta',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ([
                'attendance_mode' => $u['attendance'],
                'enable_bk_poin' => $u['bk'],
                'enable_payroll' => 'true',
                'max_homeroom_per_teacher' => '1',
            ] as $key => $val) {
                $unitConfigs[] = [
                    'id' => (string) Str::uuid(),
                    'unit_id' => $unitId,
                    'config_key' => $key,
                    'config_value' => $val,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $ayId = (string) Str::uuid();
            $academicYearIds[$unitId] = $ayId;
            $academicYears[] = [
                'id' => $ayId,
                'unit_id' => $unitId,
                'name' => '2026/2027',
                'semester' => 'GANJIL',
                'is_active' => true,
                'start_date' => '2026-07-13',
                'end_date' => '2026-12-18',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $waveId = (string) Str::uuid();
            $waveIds[] = $waveId;
            $ppdbWaves[] = [
                'id' => $waveId,
                'unit_id' => $unitId,
                'academic_year_id' => $ayId,
                'name' => 'Gelombang 1 - '.$u['level_type'],
                'quota' => 250,
                'start_date' => '2026-01-01',
                'end_date' => '2026-06-30',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('unit_configs')->insert($unitConfigs);
        DB::table('academic_years')->insert($academicYears);
        DB::table('ppdb_waves')->insert($ppdbWaves);

        // 3. Rooms (20)
        $rooms = [];
        for ($i = 1; $i <= 20; $i++) {
            $rooms[] = [
                'id' => (string) Str::uuid(),
                'unit_id' => $faker->randomElement($unitIds),
                'code' => 'R-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'name' => 'Ruang '.$i,
                'type' => $i <= 15 ? 'CLASSROOM' : 'LAB',
                'capacity' => $faker->numberBetween(24, 36),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('rooms')->insert($rooms);

        // 4. Subjects (20)
        $subjectNames = [
            'Matematika', 'Bahasa Indonesia', 'Bahasa Inggris', 'IPA', 'IPS',
            'Pendidikan Agama', 'PKN', 'Seni Budaya', 'PJOK', 'Informatika',
            'Fisika', 'Kimia', 'Biologi', 'Ekonomi', 'Sosiologi',
            'Geografi', 'Sejarah', 'Bahasa Arab', 'Prakarya', 'Bimbingan Konseling',
        ];
        $subjects = [];
        $subjectIds = [];
        foreach ($subjectNames as $idx => $name) {
            $subId = (string) Str::uuid();
            $subjectIds[] = $subId;
            $subjects[] = [
                'id' => $subId,
                'unit_id' => $faker->randomElement($unitIds),
                'code' => 'MP-'.str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT),
                'name' => $name,
                'category' => 'GENERAL',
                'kkm' => 75.00,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('subjects')->insert($subjects);

        // 5. Employees (100)
        $employees = [];
        $employeeIds = [];
        for ($i = 1; $i <= 100; $i++) {
            $empId = (string) Str::uuid();
            $employeeIds[] = $empId;
            $employees[] = [
                'id' => $empId,
                'nip' => '198'.str_pad((string) $i, 7, '0', STR_PAD_LEFT),
                'nuptk' => $faker->numerify('################'),
                'full_name' => $faker->name(),
                'category' => $i <= 80 ? 'TEACHER' : 'STAFF',
                'employment_status' => $faker->randomElement(['PERMANENT', 'CONTRACT', 'HONORARY']),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($employees, 100) as $chunk) {
            DB::table('employees')->insert($chunk);
        }

        // 6. Classrooms (30)
        $classrooms = [];
        $classroomIds = [];
        for ($i = 1; $i <= 30; $i++) {
            $unitId = $unitIds[($i - 1) % count($unitIds)];
            $clsId = (string) Str::uuid();
            $classroomIds[] = $clsId;
            $classrooms[] = [
                'id' => $clsId,
                'unit_id' => $unitId,
                'academic_year_id' => $academicYearIds[$unitId],
                'grade_level' => $faker->numberBetween(1, 12),
                'name' => 'Kelas '.$i.$faker->randomElement(['A', 'B', 'C']),
                'homeroom_teacher_id' => $faker->randomElement($employeeIds),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('classrooms')->insert($classrooms);

        // 7. PPDB Applicants (1,000)
        $applicants = [];
        for ($i = 1; $i <= 1000; $i++) {
            $applicants[] = [
                'id' => (string) Str::uuid(),
                'wave_id' => $faker->randomElement($waveIds),
                'reg_no' => 'PPDB-2026-'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'full_name' => $faker->name(),
                'email' => $faker->unique()->safeEmail(),
                'phone' => $faker->phoneNumber(),
                'status' => $faker->randomElement(['REGISTERED', 'VERIFIED', 'ACCEPTED', 'REJECTED']),
                'test_score' => $faker->randomFloat(2, 60, 100),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($applicants, 100) as $chunk) {
            DB::table('ppdb_applicants')->insert($chunk);
        }

        // 8. Students (1,000)
        $students = [];
        $studentIds = [];
        for ($i = 1; $i <= 1000; $i++) {
            $stuId = (string) Str::uuid();
            $studentIds[] = $stuId;
            $students[] = [
                'id' => $stuId,
                'unit_id' => $faker->randomElement($unitIds),
                'nis' => '2026'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'nisn' => $faker->numerify('00########'),
                'full_name' => $faker->name(),
                'status' => 'ACTIVE',
                'parent_phone' => $faker->phoneNumber(),
                'parent_email' => $faker->safeEmail(),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($students, 100) as $chunk) {
            DB::table('students')->insert($chunk);
        }

        // 9. Invoices (1,000)
        $invoices = [];
        $invoiceIds = [];
        for ($i = 1; $i <= 1000; $i++) {
            $invId = (string) Str::uuid();
            $invoiceIds[] = $invId;
            $total = $faker->randomElement([350000, 500000, 750000, 1000000]);
            $isPaid = $i <= 500;
            $invoices[] = [
                'id' => $invId,
                'student_id' => $studentIds[$i - 1],
                'invoice_no' => 'INV-2026-'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'title' => 'SPP Bulan '.$faker->monthName(),
                'due_date' => '2026-08-10',
                'total_amount' => $total,
                'paid_amount' => $isPaid ? $total : 0,
                'status' => $isPaid ? 'PAID' : 'UNPAID',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($invoices, 100) as $chunk) {
            DB::table('invoices')->insert($chunk);
        }

        // 10. Payments (500)
        $payments = [];
        for ($i = 1; $i <= 500; $i++) {
            $payments[] = [
                'id' => (string) Str::uuid(),
                'invoice_id' => $invoiceIds[$i - 1],
                'amount' => $invoices[$i - 1]['total_amount'],
                'method' => $faker->randomElement(['CASH', 'TRANSFER', 'VA', 'QRIS']),
                'payment_date' => $now,
                'receipt_no' => 'RCP-2026-'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'is_void' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($payments, 100) as $chunk) {
            DB::table('payments')->insert($chunk);
        }

        // 11. Student Grades (1,000)
        $grades = [];
        for ($i = 1; $i <= 1000; $i++) {
            $grades[] = [
                'id' => (string) Str::uuid(),
                'student_id' => $faker->randomElement($studentIds),
                'classroom_id' => $faker->randomElement($classroomIds),
                'subject_id' => $faker->randomElement($subjectIds),
                'component_name' => $faker->randomElement(['UH1', 'UTS', 'UAS', 'TUGAS']),
                'score' => $faker->randomFloat(2, 65, 100),
                'description' => 'Nilai semester ganjil',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($grades, 100) as $chunk) {
            DB::table('student_grades')->insert($chunk);
        }

        // 12. Notification Logs (200)
        $logs = [];
        for ($i = 1; $i <= 200; $i++) {
            $logs[] = [
                'id' => (string) Str::uuid(),
                'recipient' => $faker->phoneNumber(),
                'event_key' => $faker->randomElement(['PPDB_VERIFIED', 'INVOICE_CREATED', 'PAYMENT_RECEIVED']),
                'channel' => $faker->randomElement(['WA', 'EMAIL']),
                'message' => 'Notifikasi otomatis sistem sekolah',
                'status' => $faker->randomElement(['QUEUED', 'SENT', 'FAILED']),
                'retry_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($logs, 100) as $chunk) {
            DB::table('notification_logs')->insert($chunk);
        }

        // 13. Default Hierarki Jabatan (Positions)
        $posYayasan = (string) Str::uuid();
        $posKepsek = (string) Str::uuid();
        $posWakasek = (string) Str::uuid();
        $posKtu = (string) Str::uuid();
        DB::table('positions')->insert([
            ['id' => $posYayasan, 'code' => 'YAYASAN', 'name' => 'Ketua Yayasan', 'parent_id' => null, 'level' => 1, 'scope' => 'YAYASAN', 'category' => 'STRUCTURAL', 'default_allowance' => 5000000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => $posKepsek, 'code' => 'KEPSEK', 'name' => 'Kepala Sekolah', 'parent_id' => $posYayasan, 'level' => 2, 'scope' => 'UNIT', 'category' => 'STRUCTURAL', 'default_allowance' => 2500000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => $posWakasek, 'code' => 'WAKASEK', 'name' => 'Wakil Kepala Sekolah', 'parent_id' => $posKepsek, 'level' => 3, 'scope' => 'UNIT', 'category' => 'STRUCTURAL', 'default_allowance' => 1500000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => $posKtu, 'code' => 'KTU', 'name' => 'Kepala Tata Usaha', 'parent_id' => $posKepsek, 'level' => 3, 'scope' => 'UNIT', 'category' => 'STAFF', 'default_allowance' => 1200000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::uuid(), 'code' => 'GURU', 'name' => 'Guru Mata Pelajaran', 'parent_id' => $posWakasek, 'level' => 4, 'scope' => 'UNIT', 'category' => 'TEACHER', 'default_allowance' => 300000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::uuid(), 'code' => 'STAFF_TU', 'name' => 'Staff TU & Keuangan', 'parent_id' => $posKtu, 'level' => 4, 'scope' => 'UNIT', 'category' => 'STAFF', 'default_allowance' => 250000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // 14. Default Finance Accounts & Categories
        DB::table('finance_accounts')->insert([
            ['id' => (string) Str::uuid(), 'unit_id' => null, 'code' => 'KAS-TUNAI', 'name' => 'Kas Tunai Yayasan', 'type' => 'CASH', 'account_number' => null, 'bank_name' => null, 'current_balance' => 15000000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::uuid(), 'unit_id' => null, 'code' => 'BANK-BSI', 'name' => 'Bank BSI Operasional', 'type' => 'BANK', 'account_number' => '7001234567', 'bank_name' => 'Bank Syariah Indonesia', 'current_balance' => 125000000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('finance_categories')->insert([
            ['id' => (string) Str::uuid(), 'code' => 'SPP', 'name' => 'Pembayaran SPP & Tagihan Siswa', 'type' => 'INCOME', 'is_system' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::uuid(), 'code' => 'BOS', 'name' => 'Dana Bantuan Operasional (BOS)', 'type' => 'INCOME', 'is_system' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::uuid(), 'code' => 'DONASI', 'name' => 'Dana Masuk / Donasi Lainnya', 'type' => 'INCOME', 'is_system' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::uuid(), 'code' => 'GAJI', 'name' => 'Penggajian & Honorarium (Payroll)', 'type' => 'EXPENSE', 'is_system' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::uuid(), 'code' => 'LISTRIK-AIR', 'name' => 'Listrik, Air & Internet', 'type' => 'EXPENSE', 'is_system' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::uuid(), 'code' => 'ATK-OPS', 'name' => 'ATK & Operasional Harian', 'type' => 'EXPENSE', 'is_system' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // 15. Comprehensive Dummy Data (PPDB, Tariffs, Rombel, HRIS Activities, Finance Transactions, Payroll & Audit Logs)
        $this->call(ComprehensiveDummySeeder::class);
    }
}
