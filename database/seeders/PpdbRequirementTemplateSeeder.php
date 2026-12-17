<?php

namespace Database\Seeders;

use App\Models\PpdbRequirementTemplate;
use Illuminate\Database\Seeder;

class PpdbRequirementTemplateSeeder extends Seeder
{
    public function run(): void
    {
        PpdbRequirementTemplate::updateOrCreate(
            ['name' => 'Persyaratan Standar PPDB (Umum)'],
            [
                'unit_id' => null,
                'description' => 'Paket persyaratan standar PPDB yang umum digunakan di semua jenjang (KK, Akta Kelahiran, Pas Foto, NISN) beserta berkas pendukung (Ijazah/SKL, Sertifikat, KIP, Rapor).',
                'required_documents' => [
                    [
                        'name' => 'Kartu Keluarga',
                        'type' => 'file',
                        'required' => true,
                        'notes' => 'Scan / foto Kartu Keluarga asli yang jelas',
                    ],
                    [
                        'name' => 'Akta Kelahiran',
                        'type' => 'file',
                        'required' => true,
                        'notes' => 'Scan / foto Akta Kelahiran calon siswa',
                    ],
                    [
                        'name' => 'Pas Foto 3x4',
                        'type' => 'file',
                        'required' => true,
                        'notes' => 'Foto berwarna terbaru latar belakang merah / biru',
                    ],
                    [
                        'name' => 'NISN',
                        'type' => 'number',
                        'required' => false,
                        'notes' => '10 digit Nomor Induk Siswa Nasional (bila ada)',
                    ],
                ],
                'supporting_documents' => [
                    ['name' => 'Ijazah / SKL', 'type' => 'file', 'required' => false, 'notes' => 'Scan / foto Ijazah atau SKL asli'],
                ],
                'is_active' => true,
            ]
        );
    }
}
