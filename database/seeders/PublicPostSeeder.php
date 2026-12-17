<?php

namespace Database\Seeders;

use App\Models\PublicPost;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class PublicPostSeeder extends Seeder
{
    public function run(): void
    {
        $unitId = Unit::query()->value('id');

        $posts = [
            [
                'title' => 'Pembukaan PPDB Tahun Ajaran 2026/2027 Gelombang Pertama Resmi Dibuka',
                'slug' => 'pembukaan-ppdb-2026-2027-gelombang-pertama',
                'category' => 'pengumuman',
                'excerpt' => 'Pendaftaran peserta didik baru untuk jenjang TK, SD, SMP, SMA, dan SMK kini dapat dilakukan secara daring melalui portal resmi sekolah.',
                'content' => "Penerimaan Peserta Didik Baru (PPDB) Tahun Ajaran 2026/2027 Gelombang Pertama resmi dibuka bagi seluruh calon siswa di semua unit pendidikan.\n\nOrang tua dan calon peserta didik dapat melengkapi formulir pendaftaran secara online, mengunggah berkas persyaratan (Akta Kelahiran, Kartu Keluarga, dan Rapor terakhir), serta memantau status verifikasi secara real-time melalui menu Cek Status PPDB.\n\nPanitia juga menyediakan layanan konsultasi langsung via WhatsApp dan meja informasi sekolah pada hari kerja pukul 08.00 – 15.00 WIB.",
                'days_ago' => 1,
            ],
            [
                'title' => 'Siswa SMA Meraih Medali Emas Olimpiade Sains Nasional Bidang Informatika',
                'slug' => 'siswa-sma-meraih-medali-emas-osn-informatika',
                'category' => 'prestasi',
                'excerpt' => 'Tim olimpiade sekolah berhasil membawa pulang medali emas pada ajang Olimpiade Sains Nasional tingkat provinsi dan melaju ke tingkat nasional.',
                'content' => "Kabar membanggakan datang dari tim Olimpiade Sains sekolah yang berhasil meraih Medali Emas pada bidang Informatika tingkat provinsi.\n\nKeberhasilan ini merupakan hasil pembinaan intensif klub sains, dukungan guru pembimbing, serta fasilitas laboratorium komputer yang terus ditingkatkan.\n\nKepala sekolah menyampaikan apresiasi setinggi-tingginya kepada seluruh siswa berprestasi dan berharap pencapaian ini menjadi inspirasi bagi adik kelas.",
                'days_ago' => 2,
            ],
            [
                'title' => 'Jadwal Pengambilan Rapor Semester Ganjil dan Pertemuan Orang Tua Siswa',
                'slug' => 'jadwal-pengambilan-rapor-semester-ganjil',
                'category' => 'pengumuman',
                'excerpt' => 'Informasi jadwal pembagian rapor hasil belajar siswa serta konsultasi akademik bersama wali kelas masing-masing rombel.',
                'content' => "Diberitahukan kepada seluruh orang tua/wali murid bahwa pembagian rapor hasil belajar Semester Ganjil akan dilaksanakan secara bertahap per jenjang pada hari Jumat dan Sabtu pekan depan.\n\nSelain menerima laporan hasil belajar cetak, orang tua juga dapat memantau ringkasan nilai dan rekap presensi melalui portal orang tua.\n\nMohon kehadiran Bapak/Ibu tepat waktu sesuai sesi yang telah dijadwalkan oleh wali kelas masing-masing.",
                'days_ago' => 3,
            ],
            [
                'title' => 'Workshop Literasi Digital & Keamanan Internet untuk Siswa SMP dan SMA',
                'slug' => 'workshop-literasi-digital-keamanan-internet',
                'category' => 'berita',
                'excerpt' => 'Sekolah menggelar seminar interaktif mengenai etika bermedia sosial, keamanan data pribadi, dan pemanfaatan AI secara bijak untuk belajar.',
                'content' => "Dalam rangka membangun budaya belajar yang aman di era digital, sekolah menyelenggarakan Workshop Literasi Digital yang diikuti oleh lebih dari 300 siswa.\n\nNarasumber membawakan materi praktis seputar perlindungan kata sandi, verifikasi informasi hoaks, serta cara memanfaatkan teknologi AI sebagai pendamping belajar yang bertanggung jawab.\n\nKegiatan ditutup dengan sesi tanya jawab dan kuis interaktif berhadiah buku teknologi.",
                'days_ago' => 4,
            ],
            [
                'title' => 'Pekan Kreativitas & Pentas Seni Siswa: Menumbuhkan Bakat Sejak Dini',
                'slug' => 'pekan-kreativitas-dan-pentas-seni-siswa',
                'category' => 'agenda',
                'excerpt' => 'Rangkaian acara tahunan menampilkan pameran karya siswa TK–SMK, pertunjukan musik, tari tradisional, dan bazar kewirausahaan.',
                'content' => "Pekan Kreativitas dan Pentas Seni tahun ini akan berlangsung selama tiga hari di aula utama dan halaman sekolah.\n\nSetiap unit menampilkan karya unggulan, mulai dari pameran lukisan anak TK, proyek sains SD, robotik SMP, hingga produk kreatif kewirausahaan siswa SMA dan SMK.\n\nAcara terbuka bagi seluruh orang tua dan masyarakat sekitar yang ingin melihat langsung suasana belajar di lingkungan sekolah.",
                'days_ago' => 5,
            ],
            [
                'title' => 'Tim Futsal SMK Juara 1 Turnamen Pelajar Antar-Sekolah Se-Jabodetabek',
                'slug' => 'tim-futsal-smk-juara-1-turnamen-pelajar',
                'category' => 'prestasi',
                'excerpt' => 'Dengan kerja sama tim yang solid, tim futsal sekolah sukses mempertahankan gelar juara setelah menang 3-1 di partai final.',
                'content' => "Tim futsal kebanggaan sekolah kembali menorehkan prestasi gemilang dengan menjuarai Turnamen Pelajar Antar-Sekolah setelah menundukkan lawan tangguh dengan skor akhir 3-1.\n\nPelatih menekankan bahwa kedisiplinan latihan rutin sepulang sekolah dan sportivitas menjadi kunci kemenangan tim sepanjang turnamen.\n\nPiala kemenangan diserahkan langsung saat upacara bendera hari Senin di lapangan utama.",
                'days_ago' => 7,
            ],
            [
                'title' => 'Sosialisasi Program Beasiswa Prestasi Akademik & Non-Akademik 2026',
                'slug' => 'sosialisasi-program-beasiswa-prestasi-2026',
                'category' => 'pengumuman',
                'excerpt' => 'Sekolah membuka jalur potongan biaya pendidikan hingga 50% bagi calon siswa berprestasi di bidang akademik, olahraga, maupun seni.',
                'content' => "Sebagai bentuk komitmen terhadap akses pendidikan berkualitas, yayasan kembali membuka program Beasiswa Prestasi bagi siswa aktif maupun pendaftar PPDB baru.\n\nKandidat yang memiliki peringkat 3 besar di sekolah asal atau sertifikat kejuaraan tingkat kota/provinsi dapat melampirkan bukti prestasi saat pendaftaran.\n\nSeleksi berkas dan wawancara beasiswa dilakukan bersamaan dengan jadwal verifikasi gelombang PPDB.",
                'days_ago' => 9,
            ],
            [
                'title' => 'Kunjungan Industri Siswa SMK ke Pusat Pengembangan Perangkat Lunak',
                'slug' => 'kunjungan-industri-siswa-smk-pengembangan-perangkat-lunak',
                'category' => 'berita',
                'excerpt' => 'Siswa kelas XI kompetensi keahlian Rekayasa Perangkat Lunak melihat langsung alur kerja tim engineering profesional.',
                'content' => "Sebanyak 64 siswa SMK mengikuti kegiatan kunjungan industri ke perusahaan teknologi untuk mengenal standar kerja nyata di industri perangkat lunak.\n\nPara siswa berdiskusi langsung dengan Software Engineer, UI/UX Designer, dan QA Engineer mengenai pengembangan aplikasi modern serta persiapan magang (PKL).\n\nProgram link-and-match ini rutin digelar setiap semester agar lulusan SMK siap bersaing di dunia kerja.",
                'days_ago' => 11,
            ],
            [
                'title' => 'Pelatihan Guru: Implementasi Penilaian Berbasis Proyek & E-Rapor Terpadu',
                'slug' => 'pelatihan-guru-penilaian-berbasis-proyek-e-rapor',
                'category' => 'berita',
                'excerpt' => 'Seluruh dewan guru mengikuti workshop penyelarasan rubrik penilaian proyek dan penggunaan sistem E-Rapor terbaru.',
                'content' => "Menjelang akhir semester, seluruh guru dari jenjang TK hingga SMK mengikuti pelatihan internal untuk menyelaraskan rubrik penilaian proyek dan input nilai di sistem E-Rapor.\n\nDengan sistem terintegrasi, proses rekap nilai hingga approval kepala sekolah menjadi jauh lebih cepat dan minim kesalahan input manual.\n\nPelatihan ini diharapkan meningkatkan kualitas umpan balik akademik bagi siswa dan orang tua.",
                'days_ago' => 14,
            ],
            [
                'title' => 'Agenda Open House & Trial Class Gratis untuk Calon Siswa TK dan SD',
                'slug' => 'agenda-open-house-trial-class-tk-sd',
                'category' => 'agenda',
                'excerpt' => 'Ajak buah hati merasakan pengalaman belajar menyenangkan di kelas TK dan SD serta tur fasilitas sekolah bersama guru.',
                'content' => "Bagi orang tua yang sedang mencari sekolah terbaik untuk buah hati, kami mengundang Bapak/Ibu menghadiri Open House pada akhir pekan ini.\n\nAnak-anak dapat mengikuti sesi Trial Class interaktif (bercerita, eksperimen sains sederhana, dan seni), sementara orang tua berdiskusi mengenai kurikulum, program karakter, dan rincian biaya pendidikan.\n\nKuota peserta terbatas agar sesi pendampingan berjalan optimal.",
                'days_ago' => 16,
            ],
            [
                'title' => 'Peringatan Hari Guru Nasional: Apresiasi Dedikasi Pendidik & Staf Sekolah',
                'slug' => 'peringatan-hari-guru-nasional-apresiasi-pendidik',
                'category' => 'berita',
                'excerpt' => 'Suasana haru dan penuh kehangatan mewarnai upacara serta pemberian penghargaan guru teladan di lingkungan yayasan.',
                'content' => "Peringatan Hari Guru Nasional tahun ini berlangsung meriah dengan persembahan puisi dan paduan suara dari perwakilan siswa tiap jenjang.\n\nPengurus yayasan juga memberikan penghargaan kepada guru dan tenaga kependidikan berdedikasi yang telah mengabdi dan berinovasi dalam pembelajaran.\n\nTerima kasih kepada seluruh pendidik yang terus menyalakan semangat belajar generasi masa depan.",
                'days_ago' => 19,
            ],
            [
                'title' => 'Tim Paduan Suara SD & SMP Tampil Memukau di Festival Seni Pendidikan Daerah',
                'slug' => 'tim-paduan-suara-sd-smp-festival-seni-daerah',
                'category' => 'prestasi',
                'excerpt' => 'Membawakan lagu daerah dan aransemen harmoni modern, tim paduan suara sekolah meraih predikat Penampil Terbaik.',
                'content' => "Ekstrakurikuler paduan suara gabungan jenjang SD dan SMP berhasil meraih predikat Penampil Terbaik pada Festival Seni Pendidikan Daerah.\n\nPenampilan yang memadukan harmoni vokal dan koreografi tradisional mendapat tepuk tangan meriah dari dewan juri dan penonton.\n\nPrestasi ini membuktikan pembinaan bakat seni dan akademik berjalan seimbang di sekolah.",
                'days_ago' => 22,
            ],
        ];

        foreach ($posts as $item) {
            PublicPost::query()->updateOrCreate(
                ['slug' => $item['slug']],
                [
                    'unit_id' => $unitId,
                    'title' => $item['title'],
                    'category' => $item['category'],
                    'excerpt' => $item['excerpt'],
                    'content' => $item['content'],
                    'status' => 'published',
                    'published_at' => now()->subDays($item['days_ago']),
                ]
            );
        }
    }
}
