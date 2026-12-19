<?php

namespace Database\Seeders;

use App\Models\PpdbApplicant;
use App\Models\PpdbDocument;
use App\Models\PpdbWave;
use Faker\Factory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PpdbIndenDummySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Seeder ini hanya untuk database pengembangan lokal.');
        }

        $wave = PpdbWave::where('slug', 'inden-b0dn')->firstOrFail();
        $faker = Factory::create('id_ID');
        $faker->seed(192026);
        $sections = $wave->effectiveFormSections();
        $disk = Storage::disk('public');
        $directory = 'ppdb-dummy/inden-b0dn';
        $documentPath = $directory.'/contoh-berkas.png';
        $this->writeImage($documentPath, 'DUMMY', 'CONTOH BERKAS');
        $documentUrl = $disk->url($documentPath);

        DB::transaction(function () use ($wave, $faker, $sections, $disk, $directory, $documentUrl) {
            for ($index = 1; $index <= 100; $index++) {
                $regNo = sprintf('DUMMY-INDEN-B0DN-%03d', $index);
                if (PpdbApplicant::withTrashed()->where('reg_no', $regNo)->exists()) {
                    continue;
                }

                $gender = $index % 2 === 0 ? 'female' : 'male';
                $name = $faker->firstName($gender).' '.$faker->lastName().' '.$faker->lastName();
                $parent = $faker->firstName('male').' '.$faker->lastName();
                $email = sprintf('inden-b0dn-%03d@example.test', $index);
                $phone = sprintf('0800000%05d', $index);
                $parentPhone = sprintf('0800001%05d', $index);
                $origin = sprintf('%s %s %02d', $faker->randomElement(['SD Negeri', 'SMP Negeri', 'TK Islam']), $faker->randomElement(['Cempaka', 'Cendana', 'Melati', 'Sukamaju', 'Harapan']), $faker->numberBetween(1, 12));
                $birthDate = $faker->dateTimeBetween('-16 years', '-6 years')->format('Y-m-d');
                $status = $index % 10 === 0 ? 'NEED_REVISION' : ($index % 4 === 0 ? 'VERIFIED' : 'REGISTERED');
                $photoPath = $directory.'/foto-'.$index.'.png';
                $initials = strtoupper(substr($name, 0, 1).substr(strrchr($name, ' '), 1, 1));
                $this->writeImage($photoPath, $initials, 'FOTO DUMMY');
                $photoUrl = $disk->url($photoPath);

                $answers = [];
                foreach ($sections as $section) {
                    foreach ($section['fields'] ?? [] as $field) {
                        if (in_array($field['type'], ['heading', 'description', 'divider'], true)) {
                            continue;
                        }
                        if ($status === 'NEED_REVISION' && $field['required'] && count($answers) === 1) {
                            // Leave a required value empty to demonstrate incomplete applications.
                            $answers[$field['id']] = null;

                            continue;
                        }
                        if (empty($field['required']) && $index % 3 === 0) {
                            continue;
                        }
                        $answers[$field['id']] = $this->fieldValue($field, $index, $name, $parent, $email, $phone, $origin, $birthDate, $documentUrl, $photoUrl);
                    }
                }

                $applicant = PpdbApplicant::create([
                    'wave_id' => $wave->id,
                    'reg_no' => $regNo,
                    'full_name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'origin_school' => $origin,
                    'source' => $index % 5 === 0 ? 'OFFLINE' : 'ONLINE',
                    'gender' => $gender === 'male' ? 'L' : 'P',
                    'birth_place' => $faker->city(),
                    'birth_date' => $birthDate,
                    'address' => 'Alamat contoh '.$index,
                    'parent_name' => $parent,
                    'parent_phone' => $parentPhone,
                    'status' => $status,
                    'revision_notes' => $status === 'NEED_REVISION' ? 'Contoh: lengkapi berkas persyaratan.' : null,
                    'test_score' => $wave->requires_test && $status === 'VERIFIED' ? $faker->numberBetween(65, 98) : null,
                    'form_answers' => $answers,
                    'created_at' => now()->subDays($index % 14),
                ]);

                $legacyGroups = [
                    ['items' => $wave->required_documents ?? [], 'category' => 'REQUIRED'],
                    ['items' => $wave->supporting_documents ?? [], 'category' => 'SUPPORTING'],
                    ...array_map(fn ($group) => ['items' => $group['items'] ?? [], 'category' => 'REQUIRED'], $wave->custom_requirements ?? []),
                ];
                foreach ($legacyGroups as $group) {
                    foreach ($group['items'] as $item) {
                        $field = is_string($item) ? ['name' => $item, 'type' => 'file'] : $item;
                        $label = trim((string) ($field['name'] ?? ''));
                        if ($label === '' || ($group['category'] === 'SUPPORTING' && $index % 3 === 0)) {
                            continue;
                        }
                        $type = $field['type'] ?? 'file';
                        $value = $this->fieldValue(['label' => $label, 'type' => $type], $index, $name, $parent, $email, $phone, $origin, $birthDate, $documentUrl, $photoUrl);
                        PpdbDocument::firstOrCreate(
                            ['applicant_id' => $applicant->id, 'doc_name' => $label, 'category' => $group['category']],
                            ['file_path' => is_array($value) ? ($value[0] ?? null) : $value, 'verification_status' => $status === 'VERIFIED' ? 'VALID' : 'PENDING', 'notes' => 'Data dummy lokal']
                        );
                    }
                }
            }
        });

        $count = $wave->applicants()->where('reg_no', 'like', 'DUMMY-INDEN-B0DN-%')->count();
        $this->command?->info("Gelombang {$wave->name}: {$count} pendaftar dummy tersedia.");
    }

    private function fieldValue(array $field, int $index, string $name, string $parent, string $email, string $phone, string $origin, string $birthDate, string $documentUrl, string $photoUrl): string|array
    {
        $label = mb_strtolower($field['label'] ?? '');
        $portrait = preg_match('/pas\s*foto|foto\s*(calon|siswa|pendaftar|diri|3x4)|^foto$|^photo$/i', $label) === 1;
        $options = $field['options'] ?? [];
        $text = match (true) {
            str_contains($label, 'nisn') => sprintf('0000000%03d', $index),
            str_contains($label, 'sekolah') => $origin,
            str_contains($label, 'wali'), str_contains($label, 'orang tua') => $parent,
            str_contains($label, 'nama') => $name,
            default => 'Contoh jawaban '.$index,
        };

        return match ($field['type']) {
            'file', 'files', 'image' => [$portrait ? $photoUrl : $documentUrl],
            'select', 'radio' => $options[0] ?? '',
            'multiselect' => array_slice($options, 0, 2),
            'number' => str_contains($label, 'nisn') ? sprintf('0000000%03d', $index) : (string) ($index + 50),
            'currency' => '100000',
            'date' => $birthDate,
            'time' => '09:00',
            'datetime-local' => $birthDate.'T09:00',
            'email' => $email,
            'tel' => $phone,
            'url' => 'https://example.test',
            'checkbox', 'switch' => '1',
            default => $text,
        };
    }

    private function writeImage(string $path, string $initials, string $caption): void
    {
        if (Storage::disk('public')->exists($path)) {
            return;
        }
        $image = imagecreatetruecolor(240, 300);
        $background = imagecolorallocate($image, 226, 232, 240);
        $foreground = imagecolorallocate($image, 71, 85, 105);
        imagefill($image, 0, 0, $background);
        imagefilledellipse($image, 120, 105, 110, 110, imagecolorallocate($image, 203, 213, 225));
        imagestring($image, 5, 120 - strlen($initials) * 5, 96, $initials, $foreground);
        imagestring($image, 4, 120 - strlen($caption) * 4, 190, $caption, $foreground);
        ob_start();
        imagepng($image);
        $content = ob_get_clean();
        imagedestroy($image);
        Storage::disk('public')->put($path, $content);
    }
}
