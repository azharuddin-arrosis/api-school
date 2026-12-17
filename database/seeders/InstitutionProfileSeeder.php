<?php

namespace Database\Seeders;

use App\Models\InstitutionProfile;
use Illuminate\Database\Seeder;

class InstitutionProfileSeeder extends Seeder
{
    public function run(): void
    {
        if (InstitutionProfile::query()->exists()) {
            return;
        }

        InstitutionProfile::create([
            'name' => 'Yayasan Belajar Bareng',
            'npsn' => '20100001',
            'address' => 'Jl. Pendidikan No. 1, Jakarta',
            'phone' => '021-5550123',
            'email' => 'info@sekolah.sch.id',
        ]);
    }
}
