<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $menus = [
            // 1. Core & Pengaturan
            [
                'code' => 'dashboard',
                'section' => 'Core & Pengaturan',
                'group_name' => 'Umum',
                'label' => 'Dashboard',
                'route' => '/dashboard',
                'icon' => 'i-lucide-layout-dashboard',
                'permission_prefix' => 'dashboard',
                'sort_order' => 10,
                'web_routes' => ['/dashboard'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/dashboard/summary', 'action' => 'read'],
                ],
                'actions' => ['read'],
            ],
            [
                'code' => 'master.profile',
                'section' => 'Core & Pengaturan',
                'group_name' => 'Master Data',
                'label' => 'Profil Instansi',
                'route' => '/master/profile',
                'icon' => 'i-lucide-building-2',
                'permission_prefix' => 'master.profile',
                'sort_order' => 20,
                'web_routes' => ['/master/profile'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/institution', 'action' => 'read'],
                    ['method' => 'PUT', 'path' => '/api/v1/institution', 'action' => 'update'],
                    ['method' => 'POST', 'path' => '/api/v1/institution/logo', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/institution/logo', 'action' => 'delete'],
                ],
                'actions' => ['read', 'update', 'delete'],
            ],
            [
                'code' => 'master.units',
                'section' => 'Core & Pengaturan',
                'group_name' => 'Master Data',
                'label' => 'Unit Jenjang',
                'route' => '/master/units',
                'icon' => 'i-lucide-school',
                'permission_prefix' => 'units',
                'sort_order' => 30,
                'web_routes' => ['/master/units', '/master/units/create', '/master/units/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/units', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/units/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/units', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/units/{id}', 'action' => 'update'],
                ],
                'actions' => ['read', 'create', 'update'],
            ],
            [
                'code' => 'master.academic_years',
                'section' => 'Core & Pengaturan',
                'group_name' => 'Master Data',
                'label' => 'Tahun Ajaran',
                'route' => '/master/academic-years',
                'icon' => 'i-lucide-calendar',
                'permission_prefix' => 'academic_years',
                'sort_order' => 40,
                'web_routes' => ['/master/academic-years', '/master/academic-years/create', '/master/academic-years/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/academic-years', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/academic-years/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/academic-years', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/academic-years/{id}', 'action' => 'update'],
                    ['method' => 'POST', 'path' => '/api/v1/academic-years/{id}/activate', 'action' => 'approve'],
                    ['method' => 'DELETE', 'path' => '/api/v1/academic-years/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete', 'approve'],
            ],
            [
                'code' => 'master.grades_majors',
                'section' => 'Core & Pengaturan',
                'group_name' => 'Master Data',
                'label' => 'Tingkat & Jurusan',
                'route' => '/master/grades-majors',
                'icon' => 'i-lucide-layers',
                'permission_prefix' => 'grade_majors',
                'sort_order' => 50,
                'web_routes' => ['/master/grades-majors', '/master/grades-majors/create', '/master/grades-majors/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/grade-majors', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/grade-majors/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/grade-majors', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/grade-majors/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/grade-majors/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'master.rooms',
                'section' => 'Core & Pengaturan',
                'group_name' => 'Master Data',
                'label' => 'Gedung & Ruangan',
                'route' => '/master/rooms',
                'icon' => 'i-lucide-door-open',
                'permission_prefix' => 'rooms',
                'sort_order' => 60,
                'web_routes' => ['/master/rooms', '/master/rooms/create', '/master/rooms/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/rooms', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/rooms/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/rooms', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/rooms/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/rooms/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'config.features',
                'section' => 'Core & Pengaturan',
                'group_name' => 'Konfigurasi Sistem',
                'label' => 'Feature Flags',
                'route' => '/config/features',
                'icon' => 'i-lucide-toggle-right',
                'permission_prefix' => 'config.features',
                'sort_order' => 70,
                'web_routes' => ['/config/features'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/units/{unitId}/configs', 'action' => 'read'],
                    ['method' => 'PUT', 'path' => '/api/v1/units/{unitId}/configs', 'action' => 'update'],
                ],
                'actions' => ['read', 'update'],
            ],
            [
                'code' => 'config.terminology',
                'section' => 'Core & Pengaturan',
                'group_name' => 'Konfigurasi Sistem',
                'label' => 'Kamus Istilah',
                'route' => '/config/terminology',
                'icon' => 'i-lucide-book-a',
                'permission_prefix' => 'config.terminology',
                'sort_order' => 80,
                'web_routes' => ['/config/terminology'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/units/{unitId}/configs', 'action' => 'read'],
                    ['method' => 'PUT', 'path' => '/api/v1/units/{unitId}/configs', 'action' => 'update'],
                ],
                'actions' => ['read', 'update'],
            ],

            // 2. Akses & Keamanan
            [
                'code' => 'access.users',
                'section' => 'Akses & Keamanan',
                'group_name' => 'Manajemen Akses',
                'label' => 'Manajemen User',
                'route' => '/access/users',
                'icon' => 'i-lucide-users',
                'permission_prefix' => 'users',
                'sort_order' => 90,
                'web_routes' => ['/access/users', '/access/users/create', '/access/users/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/rbac/users', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/rbac/users/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/rbac/users', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/rbac/users/{id}', 'action' => 'update'],
                    ['method' => 'POST', 'path' => '/api/v1/rbac/users/{id}/reset-password', 'action' => 'update'],
                ],
                'actions' => ['read', 'create', 'update'],
            ],
            [
                'code' => 'access.roles',
                'section' => 'Akses & Keamanan',
                'group_name' => 'Manajemen Akses',
                'label' => 'Role & Permission',
                'route' => '/access/roles',
                'icon' => 'i-lucide-key-round',
                'permission_prefix' => 'roles',
                'sort_order' => 100,
                'web_routes' => ['/access/roles', '/access/roles/create', '/access/roles/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/rbac/roles', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/rbac/roles/{id}', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/rbac/menus', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/rbac/permissions', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/rbac/roles', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/rbac/roles/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/rbac/roles/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'access.assignments',
                'section' => 'Akses & Keamanan',
                'group_name' => 'Manajemen Akses',
                'label' => 'Assignment Akses',
                'route' => '/access/assignments',
                'icon' => 'i-lucide-user-cog',
                'permission_prefix' => 'permissions',
                'sort_order' => 110,
                'web_routes' => ['/access/assignments'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/rbac/assignments', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/rbac/assignments', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/rbac/assignments/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/rbac/assignments/{id}', 'action' => 'delete'],
                    ['method' => 'GET', 'path' => '/api/v1/rbac/privileges', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/rbac/privileges', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/rbac/privileges/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/rbac/privileges/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],

            // 3. Admisi (PPDB)
            [
                'code' => 'ppdb.templates',
                'section' => 'Admisi (PPDB)',
                'group_name' => 'Setup & Proses PPDB',
                'label' => 'Master Persyaratan',
                'route' => '/ppdb/requirement-templates',
                'icon' => 'i-lucide-clipboard-list',
                'permission_prefix' => 'ppdb.templates',
                'sort_order' => 115,
                'web_routes' => ['/ppdb/requirement-templates', '/ppdb/requirement-templates/create', '/ppdb/requirement-templates/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/ppdb/requirement-templates', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/ppdb/requirement-templates/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/ppdb/requirement-templates', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/ppdb/requirement-templates/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/ppdb/requirement-templates/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'ppdb.waves',
                'section' => 'Admisi (PPDB)',
                'group_name' => 'Setup & Proses PPDB',
                'label' => 'Gelombang & Kuota',
                'route' => '/ppdb/waves',
                'icon' => 'i-lucide-calendar-range',
                'permission_prefix' => 'ppdb.waves',
                'sort_order' => 120,
                'web_routes' => ['/ppdb/waves', '/ppdb/waves/create', '/ppdb/waves/{id}', '/ppdb/waves/detail/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/ppdb/waves', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/ppdb/waves/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/ppdb/waves', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/ppdb/waves/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/ppdb/waves/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'ppdb.applicants',
                'section' => 'Admisi (PPDB)',
                'group_name' => 'Setup & Proses PPDB',
                'label' => 'Data Pendaftar',
                'route' => '/ppdb/applicants',
                'icon' => 'i-lucide-users',
                'permission_prefix' => 'ppdb.applicants',
                'sort_order' => 130,
                'web_routes' => ['/ppdb/applicants', '/ppdb/applicants/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/ppdb/applicants', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/ppdb/applicants/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/ppdb/applicants/{id}/resend-registration-email', 'action' => 'update'],
                ],
                'actions' => ['read', 'update'],
            ],
            [
                'code' => 'ppdb.verification',
                'section' => 'Admisi (PPDB)',
                'group_name' => 'Setup & Proses PPDB',
                'label' => 'Verifikasi & Konversi',
                'route' => '/ppdb/verification',
                'icon' => 'i-lucide-check-circle-2',
                'permission_prefix' => 'ppdb.verification',
                'sort_order' => 140,
                'web_routes' => ['/ppdb/verification'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/ppdb/applicants', 'action' => 'read'],
                    ['method' => 'PATCH', 'path' => '/api/v1/ppdb/applicants/{id}/verify', 'action' => 'approve'],
                    ['method' => 'POST', 'path' => '/api/v1/ppdb/applicants/{id}/convert', 'action' => 'approve'],
                ],
                'actions' => ['read', 'approve'],
            ],
            [
                'code' => 'ppdb.placement',
                'section' => 'Admisi (PPDB)',
                'group_name' => 'Setup & Proses PPDB',
                'label' => 'Bulk Penempatan Kelas',
                'route' => '/ppdb/placement',
                'icon' => 'i-lucide-users-round',
                'permission_prefix' => 'ppdb.placement',
                'sort_order' => 150,
                'web_routes' => ['/ppdb/placement'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/students', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/students/bulk-placement', 'action' => 'update'],
                    ['method' => 'POST', 'path' => '/api/v1/students/bulk-distribute', 'action' => 'update'],
                ],
                'actions' => ['read', 'update'],
            ],
            [
                'code' => 'ppdb.self',
                'section' => 'Admisi (PPDB)',
                'group_name' => 'Portal Pendaftar PPDB',
                'label' => 'Profil & Berkas Saya',
                'route' => '/ppdb/me',
                'icon' => 'i-lucide-user-check',
                'permission_prefix' => 'ppdb.self',
                'sort_order' => 152,
                'web_routes' => ['/ppdb/me'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/ppdb/me', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/ppdb/me', 'action' => 'update'],
                ],
                'actions' => ['read', 'update'],
            ],
            [
                'code' => 'ppdb.self_exam',
                'section' => 'Admisi (PPDB)',
                'group_name' => 'Portal Pendaftar PPDB',
                'label' => 'Kartu Ujian & Hasil Tes',
                'route' => '/ppdb/exam-card',
                'icon' => 'i-lucide-id-card',
                'permission_prefix' => 'ppdb.self_exam',
                'sort_order' => 154,
                'web_routes' => ['/ppdb/exam-card'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/ppdb/me', 'action' => 'read'],
                ],
                'actions' => ['read'],
            ],

            // 4. Kesiswaan & Akademik
            [
                'code' => 'students.list',
                'section' => 'Kesiswaan & Akademik',
                'group_name' => 'Kesiswaan',
                'label' => 'Data Induk Siswa',
                'route' => '/students/list',
                'icon' => 'i-lucide-users',
                'permission_prefix' => 'students',
                'sort_order' => 160,
                'web_routes' => ['/students/list', '/students/list/create', '/students/list/{id}', '/students/list/{id}/edit'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/students', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/students/summary', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/students/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/students', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/students/{id}', 'action' => 'update'],
                    ['method' => 'POST', 'path' => '/api/v1/students/{id}/status', 'action' => 'approve'],
                    ['method' => 'POST', 'path' => '/api/v1/students/{id}/classroom', 'action' => 'update'],
                ],
                'actions' => ['read', 'create', 'update', 'approve'],
            ],
            [
                'code' => 'students.classrooms',
                'section' => 'Kesiswaan & Akademik',
                'group_name' => 'Kesiswaan',
                'label' => 'Rombongan Belajar',
                'route' => '/students/classrooms',
                'icon' => 'i-lucide-layout-grid',
                'permission_prefix' => 'classrooms',
                'sort_order' => 170,
                'web_routes' => ['/students/classrooms', '/students/classrooms/create', '/students/classrooms/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/classrooms', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/classrooms/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/classrooms', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/classrooms/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/classrooms/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'students.leaves',
                'section' => 'Kesiswaan & Akademik',
                'group_name' => 'Kesiswaan',
                'label' => 'Cuti & Izin Siswa',
                'route' => '/students/leaves',
                'icon' => 'i-lucide-calendar-off',
                'permission_prefix' => 'student_leaves',
                'sort_order' => 180,
                'web_routes' => ['/students/leaves', '/students/leaves/create'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/student-leaves', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/student-leaves', 'action' => 'create'],
                    ['method' => 'POST', 'path' => '/api/v1/student-leaves/{id}/approve', 'action' => 'approve'],
                ],
                'actions' => ['read', 'create', 'approve'],
            ],
            [
                'code' => 'students.promotion',
                'section' => 'Kesiswaan & Akademik',
                'group_name' => 'Kesiswaan',
                'label' => 'Kenaikan & Kelulusan',
                'route' => '/students/promotion',
                'icon' => 'i-lucide-trending-up',
                'permission_prefix' => 'students.promotion',
                'sort_order' => 190,
                'web_routes' => ['/students/promotion'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/students', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/students/{id}/status', 'action' => 'approve'],
                ],
                'actions' => ['read', 'approve'],
            ],
            [
                'code' => 'schedules.slots',
                'section' => 'Kesiswaan & Akademik',
                'group_name' => 'Penjadwalan & Presensi',
                'label' => 'Slot & Jadwal Kelas',
                'route' => '/schedules/slots',
                'icon' => 'i-lucide-clock',
                'permission_prefix' => 'schedules',
                'sort_order' => 200,
                'web_routes' => ['/schedules/slots', '/schedules/slots/create'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/schedules', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/schedules', 'action' => 'create'],
                    ['method' => 'DELETE', 'path' => '/api/v1/schedules/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'delete'],
            ],
            [
                'code' => 'schedules.attendance',
                'section' => 'Kesiswaan & Akademik',
                'group_name' => 'Penjadwalan & Presensi',
                'label' => 'Presensi Siswa',
                'route' => '/schedules/attendance',
                'icon' => 'i-lucide-clipboard-check',
                'permission_prefix' => 'attendance',
                'sort_order' => 210,
                'web_routes' => ['/schedules/attendance'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/schedules', 'action' => 'read'],
                ],
                'actions' => ['read', 'create', 'update'],
            ],

            // 5. Kurikulum & Rapor
            [
                'code' => 'grades.subjects',
                'section' => 'Kurikulum & Rapor',
                'group_name' => 'Kurikulum & Penilaian',
                'label' => 'Mata Pelajaran & Bobot',
                'route' => '/grades/subjects',
                'icon' => 'i-lucide-book-open',
                'permission_prefix' => 'subjects',
                'sort_order' => 220,
                'web_routes' => ['/grades/subjects'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/subjects', 'action' => 'read'],
                ],
                'actions' => ['read', 'create', 'update'],
            ],
            [
                'code' => 'grades.input',
                'section' => 'Kurikulum & Rapor',
                'group_name' => 'Kurikulum & Penilaian',
                'label' => 'Input & Monitoring Nilai',
                'route' => '/grades/input',
                'icon' => 'i-lucide-edit-3',
                'permission_prefix' => 'grades',
                'sort_order' => 230,
                'web_routes' => ['/grades/input'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/grades', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/grades', 'action' => 'create'],
                ],
                'actions' => ['read', 'create', 'update'],
            ],
            [
                'code' => 'grades.reports',
                'section' => 'Kurikulum & Rapor',
                'group_name' => 'Kurikulum & Penilaian',
                'label' => 'Approval & Cetak Rapor',
                'route' => '/grades/reports',
                'icon' => 'i-lucide-file-text',
                'permission_prefix' => 'reports',
                'sort_order' => 240,
                'web_routes' => ['/grades/reports'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/report-cards', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/report-cards/generate', 'action' => 'create'],
                    ['method' => 'POST', 'path' => '/api/v1/report-cards/{id}/approve', 'action' => 'approve'],
                ],
                'actions' => ['read', 'create', 'approve'],
            ],

            // 6. Kepegawaian (HRIS)
            [
                'code' => 'employees.list',
                'section' => 'Kepegawaian (HRIS)',
                'group_name' => 'Data Pegawai & HRIS',
                'label' => 'Data Induk Pegawai',
                'route' => '/employees/list',
                'icon' => 'i-lucide-id-card',
                'permission_prefix' => 'employees',
                'sort_order' => 250,
                'web_routes' => ['/employees/list', '/employees/list/create', '/employees/list/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/employees', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/employees/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/employees', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/employees/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/employees/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'employees.positions',
                'section' => 'Kepegawaian (HRIS)',
                'group_name' => 'Data Pegawai & HRIS',
                'label' => 'Jabatan & Hierarki',
                'route' => '/employees/positions',
                'icon' => 'i-lucide-network',
                'permission_prefix' => 'positions',
                'sort_order' => 260,
                'web_routes' => ['/employees/positions', '/employees/positions/create', '/employees/positions/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/positions', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/positions/tree', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/positions/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/positions', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/positions/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/positions/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'employees.assignments',
                'section' => 'Kepegawaian (HRIS)',
                'group_name' => 'Data Pegawai & HRIS',
                'label' => 'Penugasan & Wali Kelas',
                'route' => '/employees/assignments',
                'icon' => 'i-lucide-user-check',
                'permission_prefix' => 'employees.assignments',
                'sort_order' => 270,
                'web_routes' => ['/employees/assignments'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/teaching/assignments', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/teaching/assignments', 'action' => 'create'],
                ],
                'actions' => ['read', 'create', 'update'],
            ],
            [
                'code' => 'employees.teaching',
                'section' => 'Kepegawaian (HRIS)',
                'group_name' => 'Data Pegawai & HRIS',
                'label' => 'Beban & Absensi Mengajar',
                'route' => '/employees/teaching',
                'icon' => 'i-lucide-book-open',
                'permission_prefix' => 'employees.teaching',
                'sort_order' => 280,
                'web_routes' => ['/employees/teaching', '/employees/teaching/create'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/teaching/sessions', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/teaching/sessions', 'action' => 'create'],
                ],
                'actions' => ['read', 'create'],
            ],
            [
                'code' => 'employees.extracurriculars',
                'section' => 'Kepegawaian (HRIS)',
                'group_name' => 'Data Pegawai & HRIS',
                'label' => 'Ekstrakurikuler & Pembina',
                'route' => '/employees/extracurriculars',
                'icon' => 'i-lucide-trophy',
                'permission_prefix' => 'extracurriculars',
                'sort_order' => 290,
                'web_routes' => ['/employees/extracurriculars', '/employees/extracurriculars/create', '/employees/extracurriculars/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/extracurriculars', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/extracurriculars/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/extracurriculars', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/extracurriculars/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/extracurriculars/{id}', 'action' => 'delete'],
                    ['method' => 'POST', 'path' => '/api/v1/extracurriculars/{id}/coaches', 'action' => 'update'],
                    ['method' => 'POST', 'path' => '/api/v1/extracurriculars/{id}/students', 'action' => 'update'],
                    ['method' => 'POST', 'path' => '/api/v1/extracurriculars/{id}/sessions', 'action' => 'create'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'employees.attendance',
                'section' => 'Kepegawaian (HRIS)',
                'group_name' => 'Data Pegawai & HRIS',
                'label' => 'Presensi, Cuti & Lembur',
                'route' => '/employees/attendance',
                'icon' => 'i-lucide-clock',
                'permission_prefix' => 'employees.attendance',
                'sort_order' => 300,
                'web_routes' => ['/employees/attendance'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/employee-attendances', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/employee-attendances', 'action' => 'create'],
                    ['method' => 'GET', 'path' => '/api/v1/leave-requests', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/leave-requests', 'action' => 'create'],
                    ['method' => 'POST', 'path' => '/api/v1/leave-requests/{id}/approve', 'action' => 'approve'],
                    ['method' => 'GET', 'path' => '/api/v1/employee-overtimes', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/employee-overtimes', 'action' => 'create'],
                    ['method' => 'POST', 'path' => '/api/v1/employee-overtimes/{id}/approve', 'action' => 'approve'],
                ],
                'actions' => ['read', 'create', 'approve'],
            ],

            // 7. Keuangan Sekolah
            [
                'code' => 'finance.transactions',
                'section' => 'Keuangan Sekolah',
                'group_name' => 'Keuangan & Kas Global',
                'label' => 'Kas Masuk & Belanja Harian',
                'route' => '/finance/transactions',
                'icon' => 'i-lucide-arrow-left-right',
                'permission_prefix' => 'finance.transactions',
                'sort_order' => 310,
                'web_routes' => ['/finance/transactions', '/finance/transactions/create', '/finance/transactions/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/finance/transactions/summary', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/finance/transactions', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/finance/transactions/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/transactions', 'action' => 'create'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/transactions/{id}/void', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'delete'],
            ],
            [
                'code' => 'finance.accounts',
                'section' => 'Keuangan Sekolah',
                'group_name' => 'Keuangan & Kas Global',
                'label' => 'Akun Kas & Kategori',
                'route' => '/finance/accounts',
                'icon' => 'i-lucide-landmark',
                'permission_prefix' => 'finance.accounts',
                'sort_order' => 320,
                'web_routes' => ['/finance/accounts', '/finance/accounts/create'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/finance/accounts', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/finance/accounts/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/accounts', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/finance/accounts/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/finance/accounts/{id}', 'action' => 'delete'],
                    ['method' => 'GET', 'path' => '/api/v1/finance/categories', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/categories', 'action' => 'create'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'finance.tariffs',
                'section' => 'Keuangan Sekolah',
                'group_name' => 'Keuangan & Kas Global',
                'label' => 'Master Tarif & Beasiswa',
                'route' => '/finance/tariffs',
                'icon' => 'i-lucide-tags',
                'permission_prefix' => 'finance.tariffs',
                'sort_order' => 330,
                'web_routes' => ['/finance/tariffs', '/finance/tariffs/create', '/finance/tariffs/{id}'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/finance/tariffs', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/finance/tariffs/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/tariffs', 'action' => 'create'],
                    ['method' => 'PATCH', 'path' => '/api/v1/finance/tariffs/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'path' => '/api/v1/finance/tariffs/{id}', 'action' => 'delete'],
                ],
                'actions' => ['read', 'create', 'update', 'delete'],
            ],
            [
                'code' => 'finance.invoices',
                'section' => 'Keuangan Sekolah',
                'group_name' => 'Keuangan & Kas Global',
                'label' => 'Tagihan & Pembayaran',
                'route' => '/finance/invoices',
                'icon' => 'i-lucide-receipt',
                'permission_prefix' => 'finance.invoices',
                'sort_order' => 340,
                'web_routes' => ['/finance/invoices', '/finance/invoices/create'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/finance/invoices', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/invoices', 'action' => 'create'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/payments', 'action' => 'approve'],
                ],
                'actions' => ['read', 'create', 'approve'],
            ],
            [
                'code' => 'finance.payroll',
                'section' => 'Keuangan Sekolah',
                'group_name' => 'Keuangan & Kas Global',
                'label' => 'Penggajian (Payroll)',
                'route' => '/finance/payroll',
                'icon' => 'i-lucide-banknote',
                'permission_prefix' => 'finance.payroll',
                'sort_order' => 350,
                'web_routes' => ['/finance/payroll'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/finance/payroll/components', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/payroll/components', 'action' => 'create'],
                    ['method' => 'DELETE', 'path' => '/api/v1/finance/payroll/components/{id}', 'action' => 'delete'],
                    ['method' => 'GET', 'path' => '/api/v1/finance/payroll/salaries', 'action' => 'read'],
                    ['method' => 'PUT', 'path' => '/api/v1/finance/payroll/employees/{employeeId}/salary', 'action' => 'update'],
                    ['method' => 'GET', 'path' => '/api/v1/finance/payroll/runs', 'action' => 'read'],
                    ['method' => 'GET', 'path' => '/api/v1/finance/payroll/runs/{id}', 'action' => 'read'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/payroll/runs/generate', 'action' => 'create'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/payroll/runs/{id}/approve', 'action' => 'approve'],
                    ['method' => 'POST', 'path' => '/api/v1/finance/payroll/runs/{id}/pay', 'action' => 'approve'],
                ],
                'actions' => ['read', 'create', 'update', 'delete', 'approve'],
            ],

            // 8. Komunikasi
            [
                'code' => 'notifications.templates',
                'section' => 'Komunikasi',
                'group_name' => 'Notifikasi',
                'label' => 'Template & Broadcast',
                'route' => '/notifications/templates',
                'icon' => 'i-lucide-message-square',
                'permission_prefix' => 'notifications.templates',
                'sort_order' => 360,
                'web_routes' => ['/notifications/templates'],
                'api_endpoints' => [
                    ['method' => 'POST', 'path' => '/api/v1/notifications/send', 'action' => 'create'],
                ],
                'actions' => ['read', 'create'],
            ],
            [
                'code' => 'notifications.logs',
                'section' => 'Komunikasi',
                'group_name' => 'Notifikasi',
                'label' => 'Log Pengiriman',
                'route' => '/notifications/logs',
                'icon' => 'i-lucide-history',
                'permission_prefix' => 'notifications.logs',
                'sort_order' => 370,
                'web_routes' => ['/notifications/logs'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/notifications/logs', 'action' => 'read'],
                ],
                'actions' => ['read'],
            ],
            [
                'code' => 'portal.dashboard',
                'section' => 'Komunikasi',
                'group_name' => 'Portal',
                'label' => 'Portal Ortu/Siswa',
                'route' => '/portal/dashboard',
                'icon' => 'i-lucide-home',
                'permission_prefix' => 'portal',
                'sort_order' => 380,
                'web_routes' => ['/portal/dashboard'],
                'api_endpoints' => [
                    ['method' => 'GET', 'path' => '/api/v1/auth/me', 'action' => 'read'],
                ],
                'actions' => ['read'],
            ],
        ];

        $superAdminId = DB::table('roles')->where('code', 'SUPER_ADMIN')->value('id');
        $scopeYayasanModules = ['roles', 'permissions', 'users', 'master.profile', 'audit.logs'];

        foreach ($menus as $item) {
            $menuId = DB::table('menus')->where('code', $item['code'])->value('id') ?: (string) Str::uuid();

            DB::table('menus')->updateOrInsert(
                ['code' => $item['code']],
                [
                    'id' => $menuId,
                    'parent_id' => null,
                    'section' => $item['section'],
                    'group_name' => $item['group_name'] ?? null,
                    'label' => $item['label'],
                    'route' => $item['route'],
                    'web_routes' => json_encode($item['web_routes']),
                    'api_endpoints' => json_encode($item['api_endpoints']),
                    'icon' => $item['icon'],
                    'permission_prefix' => $item['permission_prefix'],
                    'sort_order' => $item['sort_order'],
                    'is_active' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );

            if ($superAdminId) {
                DB::table('role_menus')->updateOrInsert(
                    ['role_id' => $superAdminId, 'menu_id' => $menuId],
                    [
                        'id' => DB::table('role_menus')->where('role_id', $superAdminId)->where('menu_id', $menuId)->value('id') ?: (string) Str::uuid(),
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }

            foreach ($item['actions'] as $action) {
                $permCode = $item['permission_prefix'].'.'.$action;
                $permId = DB::table('permissions')->where('code', $permCode)->value('id') ?: (string) Str::uuid();

                DB::table('permissions')->updateOrInsert(
                    ['code' => $permCode],
                    [
                        'id' => $permId,
                        'menu_id' => $menuId,
                        'module' => $item['permission_prefix'],
                        'name' => $item['label'].' — '.ucfirst($action),
                        'action' => strtoupper($action),
                        'scope_mode' => in_array($item['permission_prefix'], $scopeYayasanModules, true) ? 'YAYASAN' : 'UNIT',
                        'is_active' => true,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );

                if ($superAdminId) {
                    DB::table('role_permissions')->updateOrInsert(
                        ['role_id' => $superAdminId, 'permission_id' => $permId],
                        [
                            'id' => DB::table('role_permissions')->where('role_id', $superAdminId)->where('permission_id', $permId)->value('id') ?: (string) Str::uuid(),
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                }
            }
        }

        // Pastikan role APPLICANT hanya memiliki akses self-service PPDB (tidak boleh melihat daftar pendaftar lain).
        $applicantRoleId = DB::table('roles')->where('code', 'APPLICANT')->value('id');
        if ($applicantRoleId) {
            $revokedMenuIds = DB::table('menus')
                ->whereIn('code', ['ppdb.templates', 'ppdb.waves', 'ppdb.applicants', 'ppdb.verification', 'ppdb.placement'])
                ->pluck('id');
            if ($revokedMenuIds->isNotEmpty()) {
                DB::table('role_menus')
                    ->where('role_id', $applicantRoleId)
                    ->whereIn('menu_id', $revokedMenuIds)
                    ->delete();
            }

            $revokedPermIds = DB::table('permissions')
                ->where('code', 'like', 'ppdb.applicants.%')
                ->pluck('id');
            if ($revokedPermIds->isNotEmpty()) {
                DB::table('role_permissions')
                    ->where('role_id', $applicantRoleId)
                    ->whereIn('permission_id', $revokedPermIds)
                    ->delete();
            }

            $selfMenuIds = DB::table('menus')
                ->whereIn('code', ['ppdb.self', 'ppdb.self_exam'])
                ->pluck('id');
            foreach ($selfMenuIds as $menuId) {
                DB::table('role_menus')->updateOrInsert(
                    ['role_id' => $applicantRoleId, 'menu_id' => $menuId],
                    [
                        'id' => DB::table('role_menus')->where('role_id', $applicantRoleId)->where('menu_id', $menuId)->value('id') ?: (string) Str::uuid(),
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }

            $selfPermIds = DB::table('permissions')
                ->whereIn('code', ['ppdb.self.read', 'ppdb.self.update', 'ppdb.self_exam.read'])
                ->pluck('id');
            foreach ($selfPermIds as $permId) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $applicantRoleId, 'permission_id' => $permId],
                    [
                        'id' => DB::table('role_permissions')->where('role_id', $applicantRoleId)->where('permission_id', $permId)->value('id') ?: (string) Str::uuid(),
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }
    }
}
