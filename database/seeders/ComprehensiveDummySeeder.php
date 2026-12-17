<?php

namespace Database\Seeders;

use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ComprehensiveDummySeeder extends Seeder
{
    public function run(): void
    {
        $faker = Faker::create('id_ID');
        $now = now()->toDateTimeString();
        $today = now()->toDateString();

        $adminId = DB::table('users')->value('id');
        $units = DB::table('units')->get();
        $academicYears = DB::table('academic_years')->get()->keyBy('unit_id');
        $positions = DB::table('positions')->get()->keyBy('code');
        $waves = DB::table('ppdb_waves')->get();
        $accounts = DB::table('finance_accounts')->get()->keyBy('code');
        $categories = DB::table('finance_categories')->get()->keyBy('code');

        if ($units->isEmpty()) {
            return;
        }

        // 1. Pastikan Employees = 1000 data, masing-masing punya position_id & unit_id
        $guruPosId = $positions->get('GURU')?->id;
        $staffPosId = $positions->get('STAFF_TU')?->id;
        $kepsekPosId = $positions->get('KEPSEK')?->id;

        $existingEmployees = DB::table('employees')->get();
        foreach ($existingEmployees as $idx => $emp) {
            $unit = $units[$idx % $units->count()];
            $posId = $emp->category === 'TEACHER'
                ? ($idx % 10 === 0 && $kepsekPosId ? $kepsekPosId : $guruPosId)
                : $staffPosId;

            DB::table('employees')->where('id', $emp->id)->update([
                'position_id' => $posId,
                'unit_id' => $unit->id,
                'phone' => $faker->phoneNumber(),
                'email' => Str::slug($emp->full_name, '.').'.'.$idx.'@sekolah.id',
                'join_date' => now()->subMonths(rand(6, 48))->toDateString(),
                'updated_at' => $now,
            ]);
        }

        $empNeeded = max(0, 1000 - $existingEmployees->count());
        $newEmployees = [];
        for ($i = 1; $i <= $empNeeded; $i++) {
            $unit = $units[$i % $units->count()];
            $cat = $i % 4 === 0 ? 'STAFF' : 'TEACHER';
            $name = $faker->name();
            $newEmployees[] = [
                'id' => (string) Str::uuid(),
                'nip' => 'NIP-'.str_pad((string) (10000 + $i), 6, '0', STR_PAD_LEFT),
                'nuptk' => 'NUPTK-'.str_pad((string) (20000 + $i), 6, '0', STR_PAD_LEFT),
                'full_name' => $name,
                'category' => $cat,
                'employment_status' => $faker->randomElement(['PERMANENT', 'CONTRACT', 'HONORARY']),
                'position_id' => $cat === 'TEACHER' ? $guruPosId : $staffPosId,
                'unit_id' => $unit->id,
                'phone' => $faker->phoneNumber(),
                'email' => Str::slug($name, '.').'.u'.$i.'@sekolah.id',
                'join_date' => now()->subMonths(rand(3, 60))->toDateString(),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($newEmployees, 250) as $chunk) {
            DB::table('employees')->insert($chunk);
        }
        $employees = DB::table('employees')->get();

        // Hubungkan setiap unit ke seorang Kepala Sekolah (principal_id) dari employees
        foreach ($units as $idx => $u) {
            $principal = $employees[$idx % $employees->count()];
            DB::table('units')->where('id', $u->id)->update([
                'principal_id' => $principal->id,
                'principal_name' => $principal->full_name,
                'updated_at' => $now,
            ]);
        }

        // 2. Pastikan Rooms = 1000 data (dengan unit_id & building)
        $buildings = ['Gedung A', 'Gedung B', 'Gedung C', 'Gedung D'];
        $existingRooms = DB::table('rooms')->get();
        foreach ($existingRooms as $idx => $room) {
            DB::table('rooms')->where('id', $room->id)->update([
                'building' => $buildings[$idx % count($buildings)],
                'updated_at' => $now,
            ]);
        }
        $roomsNeeded = max(0, 1000 - $existingRooms->count());
        $newRooms = [];
        for ($i = 1; $i <= $roomsNeeded; $i++) {
            $unit = $units[$i % $units->count()];
            $newRooms[] = [
                'id' => (string) Str::uuid(),
                'unit_id' => $unit->id,
                'building' => $buildings[$i % count($buildings)],
                'code' => 'R-'.$unit->level_type.'-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'name' => 'Ruang '.$unit->level_type.' '.$i,
                'type' => $faker->randomElement(['CLASSROOM', 'LAB', 'WORKSHOP', 'HALL']),
                'capacity' => rand(24, 40),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($newRooms, 250) as $chunk) {
            DB::table('rooms')->insert($chunk);
        }

        // 3. Pastikan Grade Majors = 1000 data (dengan unit_id)
        $gradeMajors = [];
        for ($i = 1; $i <= 1000; $i++) {
            $u = $units[$i % $units->count()];
            $lvl = match ($u->level_type) {
                'TK' => ($i % 2) + 1,
                'SD' => ($i % 6) + 1,
                'SMP' => ($i % 3) + 7,
                default => ($i % 3) + 10,
            };
            $gradeMajors[] = [
                'id' => (string) Str::uuid(),
                'unit_id' => $u->id,
                'grade_level' => $lvl,
                'grade_label' => 'Tingkat '.$lvl,
                'major_code' => in_array($u->level_type, ['SMA', 'SMK'], true) ? ($i % 2 === 0 ? 'IPA-'.$i : 'RPL-'.$i) : null,
                'major_name' => in_array($u->level_type, ['SMA', 'SMK'], true) ? 'Peminatan '.$i : 'Umum',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($gradeMajors, 250) as $chunk) {
            DB::table('grade_majors')->insert($chunk);
        }

        // 4. Pastikan Classrooms (Rombel) = 1000 data + Wali Kelas
        $existingClassrooms = DB::table('classrooms')->get();
        $classNeeded = max(0, 1000 - $existingClassrooms->count());
        $newClassrooms = [];
        for ($i = 1; $i <= $classNeeded; $i++) {
            $u = $units[$i % $units->count()];
            $ayId = $academicYears->get($u->id)?->id;
            $lvl = match ($u->level_type) {
                'TK' => ($i % 2) + 1,
                'SD' => ($i % 6) + 1,
                'SMP' => ($i % 3) + 7,
                default => ($i % 3) + 10,
            };
            $newClassrooms[] = [
                'id' => (string) Str::uuid(),
                'unit_id' => $u->id,
                'academic_year_id' => $ayId,
                'grade_level' => $lvl,
                'name' => $lvl.'-'.$u->level_type.'-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'homeroom_teacher_id' => $employees[$i % $employees->count()]->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($newClassrooms, 250) as $chunk) {
            DB::table('classrooms')->insert($chunk);
        }
        $classrooms = DB::table('classrooms')->get();

        // 5. Employee Assignments = 1000 data (Wali Kelas)
        $assignments = [];
        foreach ($classrooms->take(1000) as $cls) {
            $assignments[] = [
                'id' => (string) Str::uuid(),
                'employee_id' => $cls->homeroom_teacher_id ?? $employees[0]->id,
                'unit_id' => $cls->unit_id,
                'academic_year_id' => $cls->academic_year_id,
                'position_id' => $guruPosId,
                'classroom_id' => $cls->id,
                'role_type' => 'HOMEROOM',
                'allowance_amount' => 350000,
                'is_primary' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($assignments, 250) as $chunk) {
            DB::table('employee_assignments')->insert($chunk);
        }

        // 6. PPDB Waves Inden + Fee Tariffs (1000 data)
        foreach ($units as $u) {
            $ayId = $academicYears->get($u->id)?->id;
            DB::table('ppdb_waves')->insert([
                'id' => (string) Str::uuid(),
                'unit_id' => $u->id,
                'academic_year_id' => $ayId,
                'name' => 'Gelombang Inden - '.$u->level_type,
                'wave_type' => 'INDEN',
                'description' => 'Pendaftaran dini dengan potongan uang pangkal khusus.',
                'quota' => 100,
                'start_date' => now()->subMonths(2)->toDateString(),
                'end_date' => now()->addMonths(2)->toDateString(),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $feeTariffs = [];
        for ($i = 1; $i <= 1000; $i++) {
            $u = $units[$i % $units->count()];
            $ayId = $academicYears->get($u->id)?->id;
            $feeType = $faker->randomElement(['REGISTRATION', 'ENROLLMENT', 'SPP_MONTHLY', 'BOOK', 'UNIFORM']);
            $feeTariffs[] = [
                'id' => (string) Str::uuid(),
                'unit_id' => $u->id,
                'academic_year_id' => $ayId,
                'grade_level' => $i % 2 === 0 ? (($i % 6) + 1) : null,
                'ppdb_wave_id' => null,
                'code' => 'TRF-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'name' => 'Tarif '.$feeType.' '.$u->level_type.' #'.$i,
                'fee_type' => $feeType,
                'amount' => $feeType === 'SPP_MONTHLY' ? rand(450, 950) * 1000 : rand(200, 3500) * 1000,
                'billing_cycle' => $feeType === 'SPP_MONTHLY' ? 'MONTHLY' : 'ONCE',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($feeTariffs, 250) as $chunk) {
            DB::table('fee_tariffs')->insert($chunk);
        }

        // 7. PPDB Applicants (pastikan >= 1000)
        $existingApp = DB::table('ppdb_applicants')->count();
        $appNeeded = max(0, 1000 - $existingApp);
        $applicants = [];
        for ($i = 1; $i <= $appNeeded; $i++) {
            $wave = $waves[$i % $waves->count()];
            $applicants[] = [
                'id' => (string) Str::uuid(),
                'wave_id' => $wave->id,
                'reg_no' => 'PPDB-2026-'.str_pad((string) ($existingApp + $i), 5, '0', STR_PAD_LEFT),
                'full_name' => $faker->name(),
                'email' => 'ppdb.'.($existingApp + $i).'@mail.id',
                'phone' => $faker->phoneNumber(),
                'status' => $faker->randomElement(['REGISTERED', 'VERIFIED', 'ACCEPTED', 'CONVERTED']),
                'test_score' => $faker->randomFloat(2, 70, 98),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($applicants, 250) as $chunk) {
            DB::table('ppdb_applicants')->insert($chunk);
        }

        // 8. Tambahkan siswa non-aktif/calon siswa/mutasi/lulus/DO + Classroom Students
        $extraStudents = [];
        $extraStatuses = ['PROSPECTIVE', 'INACTIVE', 'TRANSFERRED_OUT', 'GRADUATED', 'DROPPED'];
        foreach ($extraStatuses as $sIdx => $st) {
            for ($k = 1; $k <= 40; $k++) {
                $u = $units[$k % $units->count()];
                $extraStudents[] = [
                    'id' => (string) Str::uuid(),
                    'unit_id' => $u->id,
                    'nis' => $st === 'PROSPECTIVE' ? null : 'NIS-'.$st[0].'-'.str_pad((string) ($sIdx * 100 + $k), 5, '0', STR_PAD_LEFT),
                    'nisn' => '009'.str_pad((string) ($sIdx * 1000 + $k), 7, '0', STR_PAD_LEFT),
                    'full_name' => $faker->name(),
                    'status' => $st,
                    'status_reason' => match ($st) {
                        'INACTIVE' => 'Cuti akademik sementara',
                        'TRANSFERRED_OUT' => 'Pindah domisili orang tua',
                        'GRADUATED' => 'Lulus tahun ajaran sebelumnya',
                        'DROPPED' => 'Mengundurkan diri',
                        default => 'Pendaftar PPDB belum aktivasi',
                    },
                    'status_changed_at' => $today,
                    'entry_type' => $st === 'PROSPECTIVE' && $k % 2 === 0 ? 'PPDB_INDEN' : 'PPDB_REGULAR',
                    'parent_phone' => $faker->phoneNumber(),
                    'parent_email' => 'ortu.'.$sIdx.'.'.$k.'@mail.id',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($extraStudents, 250) as $chunk) {
            DB::table('students')->insert($chunk);
        }

        // Classroom Students = 1000 data (setiap siswa aktif ditempatkan ke rombel)
        $students = DB::table('students')->where('status', 'ACTIVE')->get();
        $classroomsByUnit = $classrooms->groupBy('unit_id');
        $classroomStudents = [];
        $studentClassMap = [];
        foreach ($students->take(1000) as $idx => $stu) {
            $unitClasses = $classroomsByUnit->get($stu->unit_id);
            if ($unitClasses && $unitClasses->isNotEmpty()) {
                $cls = $unitClasses[$idx % $unitClasses->count()];
                $studentClassMap[$stu->id] = $cls;
                $classroomStudents[] = [
                    'id' => (string) Str::uuid(),
                    'classroom_id' => $cls->id,
                    'student_id' => $stu->id,
                    'academic_year_id' => $cls->academic_year_id,
                    'semester' => 'GANJIL',
                    'status' => 'ACTIVE',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($classroomStudents, 250) as $chunk) {
            DB::table('classroom_students')->insert($chunk);
        }

        // 9. Student Attendances = 1000 data
        $studentAttendances = [];
        foreach ($students->take(1000) as $idx => $stu) {
            $cls = $studentClassMap[$stu->id] ?? $classrooms[0];
            $studentAttendances[] = [
                'id' => (string) Str::uuid(),
                'student_id' => $stu->id,
                'classroom_id' => $cls->id,
                'schedule_id' => null,
                'date' => now()->subDays($idx % 10)->toDateString(),
                'status' => $faker->randomElement(['PRESENT', 'PRESENT', 'PRESENT', 'SICK', 'PERMIT', 'ALPHA']),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($studentAttendances, 250) as $chunk) {
            DB::table('student_attendances')->insert($chunk);
        }

        // 10. Schedules (pastikan 1000 data), Teaching Assignments & Teaching Sessions = 1000 data masing-masing
        $subjects = DB::table('subjects')->get();
        $allRooms = DB::table('rooms')->get();
        $existingSchedules = DB::table('schedules')->get();
        $schedNeeded = max(0, 1000 - $existingSchedules->count());
        $newSchedules = [];
        if ($subjects->isNotEmpty() && $classrooms->isNotEmpty() && $employees->isNotEmpty()) {
            for ($i = 0; $i < $schedNeeded; $i++) {
                $cls = $classrooms[$i % $classrooms->count()];
                $newSchedules[] = [
                    'id' => (string) Str::uuid(),
                    'classroom_id' => $cls->id,
                    'subject_id' => $subjects[$i % $subjects->count()]->id,
                    'teacher_id' => $employees[$i % $employees->count()]->id,
                    'room_id' => $allRooms->isNotEmpty() ? $allRooms[$i % $allRooms->count()]->id : null,
                    'academic_year_id' => $cls->academic_year_id,
                    'semester' => 'GANJIL',
                    'day_of_week' => ($i % 5) + 1,
                    'start_time' => sprintf('%02d:00:00', 7 + ($i % 6)),
                    'end_time' => sprintf('%02d:30:00', 8 + ($i % 6)),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($newSchedules, 250) as $chunk) {
                DB::table('schedules')->insert($chunk);
            }
        }
        $schedules = DB::table('schedules')->get();
        $teachingAssignments = [];
        $teachingSessions = [];
        for ($i = 0; $i < 1000; $i++) {
            $sch = $schedules->isNotEmpty() ? $schedules[$i % $schedules->count()] : null;
            $cls = $classrooms[$i % $classrooms->count()];
            $emp = $employees[$i % $employees->count()];
            $subj = $subjects[$i % $subjects->count()];

            $teachingAssignments[] = [
                'id' => (string) Str::uuid(),
                'employee_id' => $emp->id,
                'unit_id' => $cls->unit_id,
                'academic_year_id' => $cls->academic_year_id,
                'subject_id' => $subj->id,
                'classroom_id' => $cls->id,
                'hours_per_week' => rand(2, 6),
                'notes' => 'Beban mengajar semester ganjil',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $teachingSessions[] = [
                'id' => (string) Str::uuid(),
                'schedule_id' => $sch?->id,
                'employee_id' => $emp->id,
                'classroom_id' => $cls->id,
                'subject_id' => $subj->id,
                'session_date' => now()->subDays($i % 20)->toDateString(),
                'jp_count' => 2,
                'topic' => 'Materi Pertemuan #'.($i + 1),
                'status' => 'TAUGHT',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($teachingAssignments, 250) as $chunk) {
            DB::table('employee_teaching_assignments')->insert($chunk);
        }
        foreach (array_chunk($teachingSessions, 250) as $chunk) {
            DB::table('teaching_sessions')->insert($chunk);
        }

        // 11. Extracurriculars, Coaches, Sessions, Enrollments & Attendances (1000 data)
        $ekskulIds = [];
        $ekskulNames = ['Pramuka', 'Basket', 'Robotik', 'Tahfidz', 'PMR'];
        foreach ($units as $idx => $u) {
            $ekskulId = (string) Str::uuid();
            $ekskulIds[] = ['id' => $ekskulId, 'unit_id' => $u->id];
            $coach = $employees[$idx % $employees->count()];
            $ayId = $academicYears->get($u->id)?->id;

            DB::table('extracurriculars')->insert([
                'id' => $ekskulId,
                'unit_id' => $u->id,
                'code' => 'EKS-'.str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT),
                'name' => $ekskulNames[$idx % count($ekskulNames)].' '.$u->level_type,
                'schedule_day' => 5,
                'start_time' => '15:00:00',
                'end_time' => '16:30:00',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('employee_extracurriculars')->insert([
                'id' => (string) Str::uuid(),
                'extracurricular_id' => $ekskulId,
                'employee_id' => $coach->id,
                'academic_year_id' => $ayId,
                'role' => 'PEMBINA',
                'honor_type' => 'PER_SESSION',
                'honor_amount' => 100000,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $ekskulSessions = [];
        $ekskulSessionIds = [];
        for ($i = 0; $i < 1000; $i++) {
            $eks = $ekskulIds[$i % count($ekskulIds)];
            $sid = (string) Str::uuid();
            $ekskulSessionIds[] = $sid;
            $ekskulSessions[] = [
                'id' => $sid,
                'extracurricular_id' => $eks['id'],
                'employee_id' => $employees[$i % $employees->count()]->id,
                'session_date' => now()->subDays($i % 30)->toDateString(),
                'topic' => 'Latihan Rutin #'.($i + 1),
                'status' => 'HELD',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($ekskulSessions, 250) as $chunk) {
            DB::table('extracurricular_sessions')->insert($chunk);
        }

        $stuEkskul = [];
        $eksAtt = [];
        foreach ($students->take(1000) as $idx => $stu) {
            $eks = $ekskulIds[$idx % count($ekskulIds)];
            $ayId = $academicYears->get($stu->unit_id)?->id;
            $stuEkskul[] = [
                'id' => (string) Str::uuid(),
                'extracurricular_id' => $eks['id'],
                'student_id' => $stu->id,
                'academic_year_id' => $ayId,
                'grade' => $faker->randomElement(['A', 'A', 'B']),
                'notes' => 'Aktif mengikuti kegiatan',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $eksAtt[] = [
                'id' => (string) Str::uuid(),
                'session_id' => $ekskulSessionIds[$idx % count($ekskulSessionIds)],
                'student_id' => $stu->id,
                'status' => 'PRESENT',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($stuEkskul, 250) as $chunk) {
            DB::table('student_extracurriculars')->insert($chunk);
        }
        foreach (array_chunk($eksAtt, 250) as $chunk) {
            DB::table('extracurricular_attendances')->insert($chunk);
        }

        // 12. Employee Attendances, Leave Requests & Overtimes = 1000 data masing-masing
        $empAttendances = [];
        $leaveRequests = [];
        $overtimes = [];
        for ($i = 0; $i < 1000; $i++) {
            $emp = $employees[$i % $employees->count()];
            $unit = $units[$i % $units->count()];
            $empAttendances[] = [
                'id' => (string) Str::uuid(),
                'employee_id' => $emp->id,
                'unit_id' => $unit->id,
                'date' => now()->subDays($i % 30)->toDateString(),
                'check_in' => '07:10:00',
                'check_out' => '15:30:00',
                'status' => $i % 10 === 0 ? 'LATE' : 'PRESENT',
                'notes' => 'Absensi harian reguler',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $leaveRequests[] = [
                'id' => (string) Str::uuid(),
                'employee_id' => $emp->id,
                'type' => $faker->randomElement(['ANNUAL', 'SICK', 'PERMIT']),
                'start_date' => now()->addDays(($i % 20) + 1)->toDateString(),
                'end_date' => now()->addDays(($i % 20) + 2)->toDateString(),
                'reason' => 'Keperluan pribadi #'.($i + 1),
                'status' => $i % 2 === 0 ? 'APPROVED' : 'PENDING',
                'approved_by' => $i % 2 === 0 ? $employees[0]->id : null,
                'approved_at' => $i % 2 === 0 ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $overtimes[] = [
                'id' => (string) Str::uuid(),
                'employee_id' => $emp->id,
                'unit_id' => $unit->id,
                'overtime_date' => now()->subDays($i % 25)->toDateString(),
                'start_time' => '16:00:00',
                'end_time' => '18:30:00',
                'duration_hours' => 2.50,
                'overtime_type' => $i % 5 === 0 ? 'WEEKEND_HOLIDAY' : 'WEEKDAY',
                'reason' => 'Lembur operasional #'.($i + 1),
                'status' => $i % 3 === 0 ? 'PENDING' : 'APPROVED',
                'approved_by' => $i % 3 === 0 ? null : $employees[0]->id,
                'approved_at' => $i % 3 === 0 ? null : $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($empAttendances, 250) as $chunk) {
            DB::table('employee_attendances')->insert($chunk);
        }
        foreach (array_chunk($leaveRequests, 250) as $chunk) {
            DB::table('leave_requests')->insert($chunk);
        }
        foreach (array_chunk($overtimes, 250) as $chunk) {
            DB::table('employee_overtimes')->insert($chunk);
        }

        // 13. Report Cards = 1000 data
        $reportCards = [];
        foreach ($students->take(1000) as $stu) {
            $cls = $studentClassMap[$stu->id] ?? $classrooms[0];
            $reportCards[] = [
                'id' => (string) Str::uuid(),
                'student_id' => $stu->id,
                'academic_year_id' => $cls->academic_year_id,
                'classroom_id' => $cls->id,
                'status' => 'FINAL',
                'extracurricular_summary' => json_encode([['name' => 'Pramuka', 'grade' => 'A', 'notes' => 'Sangat baik']]),
                'attendance_summary' => json_encode(['PRESENT' => 88, 'SICK' => 1, 'PERMIT' => 1, 'ALPHA' => 0]),
                'homeroom_summary' => 'Siswa menunjukkan perkembangan akademik dan karakter yang sangat baik.',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($reportCards, 250) as $chunk) {
            DB::table('report_cards')->insert($chunk);
        }

        // 14. Invoices, Payments & Finance Transactions = 1000 data
        $kasTunaiId = $accounts->get('KAS-TUNAI')?->id;
        $bankBsiId = $accounts->get('BANK-BSI')?->id;
        $catSppId = $categories->get('SPP')?->id;
        $catBosId = $categories->get('BOS')?->id;
        $catListrikId = $categories->get('LISTRIK-AIR')?->id;
        $catAtkId = $categories->get('ATK-OPS')?->id;
        $catGajiId = $categories->get('GAJI')?->id;

        $existingInvCount = DB::table('invoices')->count();
        $existingPayCount = DB::table('payments')->count();
        $invNeeded = max(0, 1000 - $existingInvCount);
        $invoices = [];
        $payments = [];
        $trxList = [];
        foreach ($students->take($invNeeded) as $idx => $stu) {
            $invId = (string) Str::uuid();
            $isPaid = $idx % 4 !== 0;
            $seq = $existingInvCount + $idx + 1;
            $invoices[] = [
                'id' => $invId,
                'student_id' => $stu->id,
                'invoice_no' => 'INV-2026-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT),
                'title' => 'SPP Bulan Desember 2026',
                'total_amount' => 750000,
                'paid_amount' => $isPaid ? 750000 : 0,
                'status' => $isPaid ? 'PAID' : 'UNPAID',
                'due_date' => now()->addDays(10)->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($isPaid && $bankBsiId && $catSppId) {
                $payId = (string) Str::uuid();
                $paySeq = $existingPayCount + count($payments) + 1;
                $payments[] = [
                    'id' => $payId,
                    'invoice_id' => $invId,
                    'receipt_no' => 'RCP-2026-'.str_pad((string) $paySeq, 5, '0', STR_PAD_LEFT),
                    'amount' => 750000,
                    'method' => 'TRANSFER',
                    'payment_date' => $today,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $trxList[] = [
                    'id' => (string) Str::uuid(),
                    'transaction_no' => 'TRX-2026-SPP-'.str_pad((string) ($idx + 1), 5, '0', STR_PAD_LEFT),
                    'unit_id' => $stu->unit_id,
                    'account_id' => $bankBsiId,
                    'category_id' => $catSppId,
                    'type' => 'INCOME',
                    'amount' => 750000,
                    'transaction_date' => $today,
                    'description' => 'Pembayaran SPP '.$stu->full_name,
                    'reference_type' => 'PAYMENT',
                    'reference_id' => $payId,
                    'status' => 'POSTED',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($invoices, 250) as $chunk) {
            DB::table('invoices')->insert($chunk);
        }
        foreach (array_chunk($payments, 250) as $chunk) {
            DB::table('payments')->insert($chunk);
        }

        // Tambah transaksi operasional (Dana Masuk BOS + Belanja Listrik/ATK) supaya total >= 1000
        $extraTrxNeeded = max(0, 1000 - count($trxList));
        for ($i = 1; $i <= $extraTrxNeeded; $i++) {
            $isIncome = $i % 3 === 0;
            $trxList[] = [
                'id' => (string) Str::uuid(),
                'transaction_no' => 'TRX-2026-OPS-'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'unit_id' => $units[$i % $units->count()]->id,
                'account_id' => $isIncome ? $bankBsiId : $kasTunaiId,
                'category_id' => $isIncome ? $catBosId : ($i % 2 === 0 ? $catListrikId : $catAtkId),
                'type' => $isIncome ? 'INCOME' : 'EXPENSE',
                'amount' => $isIncome ? 5000000 : rand(150, 2500) * 1000,
                'transaction_date' => now()->subDays($i % 30)->toDateString(),
                'description' => $isIncome ? 'Dana Masuk Operasional #'.$i : 'Belanja Harian Listrik/ATK #'.$i,
                'reference_type' => 'MANUAL',
                'reference_id' => null,
                'status' => 'POSTED',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($trxList, 250) as $chunk) {
            DB::table('finance_transactions')->insert($chunk);
        }

        // 15. Salary Components, Employee Salaries (1000), Payrolls (1000) & Payroll Items
        DB::table('salary_components')->insert([
            ['id' => (string) Str::uuid(), 'code' => 'TUNJ-TRANS', 'name' => 'Tunjangan Transport', 'type' => 'EARNING', 'calculation_type' => 'FIXED', 'default_amount' => 300000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::uuid(), 'code' => 'POT-BPJS', 'name' => 'Potongan BPJS Kesehatan', 'type' => 'DEDUCTION', 'calculation_type' => 'FIXED', 'default_amount' => 150000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $empSalaries = [];
        $payrolls = [];
        $payrollItems = [];
        $payrollTrx = [];
        foreach ($employees->take(1000) as $idx => $emp) {
            $base = $emp->category === 'TEACHER' ? 4000000 : 3500000;
            $allow = 600000;
            $deduct = 150000;
            $net = $base + $allow - $deduct;
            $isPaid = $idx % 2 === 0;
            $payrollId = (string) Str::uuid();

            $empSalaries[] = [
                'id' => (string) Str::uuid(),
                'employee_id' => $emp->id,
                'base_salary' => $base,
                'standard_teaching_hours' => 24,
                'excess_hour_rate' => 50000,
                'overtime_hour_rate' => 35000,
                'alpha_deduction_rate' => 100000,
                'bank_name' => 'Bank BSI',
                'bank_account_number' => '70099'.str_pad((string) ($idx + 1), 5, '0', STR_PAD_LEFT),
                'effective_date' => '2026-07-01',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $payrolls[] = [
                'id' => $payrollId,
                'unit_id' => $emp->unit_id,
                'employee_id' => $emp->id,
                'month' => (int) now()->format('n'),
                'year' => (int) now()->format('Y'),
                'base_salary' => $base,
                'total_allowances' => $allow,
                'total_deductions' => $deduct,
                'net_salary' => $net,
                'status' => $isPaid ? 'PAID' : 'APPROVED',
                'account_id' => $isPaid ? $bankBsiId : null,
                'paid_at' => $isPaid ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $payrollItems[] = [
                'id' => (string) Str::uuid(),
                'payroll_id' => $payrollId,
                'component_name' => 'Gaji Pokok',
                'type' => 'EARNING',
                'amount' => $base,
                'notes' => 'Gaji pokok bulanan',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $payrollItems[] = [
                'id' => (string) Str::uuid(),
                'payroll_id' => $payrollId,
                'component_name' => 'Tunjangan Jabatan & Transport',
                'type' => 'EARNING',
                'amount' => $allow,
                'notes' => 'Agregasi tunjangan',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $payrollItems[] = [
                'id' => (string) Str::uuid(),
                'payroll_id' => $payrollId,
                'component_name' => 'Potongan BPJS',
                'type' => 'DEDUCTION',
                'amount' => $deduct,
                'notes' => 'Potongan wajib',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($isPaid && $idx < 50 && $bankBsiId && $catGajiId) {
                $payrollTrx[] = [
                    'id' => (string) Str::uuid(),
                    'transaction_no' => 'TRX-2026-PAY-'.str_pad((string) ($idx + 1), 4, '0', STR_PAD_LEFT),
                    'unit_id' => $emp->unit_id,
                    'account_id' => $bankBsiId,
                    'category_id' => $catGajiId,
                    'type' => 'EXPENSE',
                    'amount' => $net,
                    'transaction_date' => $today,
                    'description' => 'Pembayaran Gaji '.$emp->full_name,
                    'reference_type' => 'PAYROLL',
                    'reference_id' => $payrollId,
                    'status' => 'POSTED',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($empSalaries, 250) as $chunk) {
            DB::table('employee_salaries')->insert($chunk);
        }
        foreach (array_chunk($payrolls, 250) as $chunk) {
            DB::table('payrolls')->insert($chunk);
        }
        foreach (array_chunk($payrollItems, 250) as $chunk) {
            DB::table('payroll_items')->insert($chunk);
        }
        foreach (array_chunk($payrollTrx, 250) as $chunk) {
            DB::table('finance_transactions')->insert($chunk);
        }

        // 16. Notification Logs (top up ke >= 1000) & Audit Logs (1000 data)
        $notifCount = DB::table('notification_logs')->count();
        $notifNeeded = max(0, 1000 - $notifCount);
        $extraLogs = [];
        for ($i = 1; $i <= $notifNeeded; $i++) {
            $extraLogs[] = [
                'id' => (string) Str::uuid(),
                'recipient' => $faker->phoneNumber(),
                'event_key' => $faker->randomElement(['PPDB_VERIFIED', 'INVOICE_CREATED', 'PAYMENT_RECEIVED', 'PAYROLL_PAID']),
                'channel' => $faker->randomElement(['WA', 'EMAIL']),
                'message' => 'Notifikasi otomatis sistem sekolah #'.$i,
                'status' => $faker->randomElement(['QUEUED', 'SENT', 'FAILED']),
                'retry_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($extraLogs, 250) as $chunk) {
            DB::table('notification_logs')->insert($chunk);
        }

        $auditLogs = [];
        $auditActions = [
            ['action' => 'LOGIN', 'table' => 'users', 'record' => $adminId, 'old' => null, 'new' => ['email' => 'admin@sekolah.id']],
            ['action' => 'CREATE', 'table' => 'positions', 'record' => $kepsekPosId, 'old' => null, 'new' => ['code' => 'KEPSEK', 'name' => 'Kepala Sekolah']],
            ['action' => 'UPDATE', 'table' => 'units', 'record' => $units[0]->id, 'old' => ['accreditation' => 'B'], 'new' => ['accreditation' => 'A']],
            ['action' => 'CREATE', 'table' => 'finance_transactions', 'record' => $kasTunaiId, 'old' => null, 'new' => ['type' => 'EXPENSE', 'amount' => 2350000]],
            ['action' => 'APPROVE', 'table' => 'employee_overtimes', 'record' => $employees[0]->id, 'old' => ['status' => 'PENDING'], 'new' => ['status' => 'APPROVED']],
            ['action' => 'CREATE', 'table' => 'payrolls', 'record' => $employees[0]->id, 'old' => null, 'new' => ['status' => 'PAID', 'month' => (int) now()->format('n')]],
        ];

        for ($i = 0; $i < 1000; $i++) {
            $tpl = $auditActions[$i % count($auditActions)];
            $auditLogs[] = [
                'id' => (string) Str::uuid(),
                'user_id' => $adminId,
                'unit_id' => $units[$i % $units->count()]->id,
                'action' => $tpl['action'],
                'table_name' => $tpl['table'],
                'record_id' => $tpl['record'],
                'old_values' => $tpl['old'] ? json_encode($tpl['old']) : null,
                'new_values' => json_encode($tpl['new']),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)',
                'created_at' => now()->subSeconds(1000 - $i)->toDateTimeString(),
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($auditLogs, 250) as $chunk) {
            DB::table('audit_logs')->insert($chunk);
        }
    }
}
