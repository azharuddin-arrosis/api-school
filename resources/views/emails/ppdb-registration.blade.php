<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <title>Pendaftaran PPDB Berhasil</title>
</head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#0f172a;">
  <table width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;overflow:hidden;">
    <tr><td align="center" style="background:#217346;padding:22px 26px;color:#fff;text-align:center;">
      <div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;opacity:.85;">Konfirmasi Registrasi PPDB</div>
      <div style="font-size:21px;font-weight:700;margin-top:5px;">{{ $institution?->name ?? 'Instansi Pendidikan' }}</div>
      <div style="font-size:12px;opacity:.9;margin-top:3px;">Bukti pendaftaran calon peserta didik</div>
    </td></tr>
    <tr><td style="padding:26px;">
      <p style="margin:0 0 14px;font-size:14px;">Halo <strong>{{ $applicant->full_name }}</strong>,</p>
      <p style="margin:0 0 18px;font-size:13px;line-height:1.6;color:#475569;">Registrasi PPDB Anda telah berhasil diterima. Simpan email ini dan nomor pendaftaran berikut untuk proses selanjutnya.</p>

      <div style="background:#ecfdf5;border:1px solid #a7f3d0;padding:16px;text-align:center;margin-bottom:22px;">
        <div style="font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#065f46;font-weight:600;">Nomor Pendaftaran</div>
        <div style="font-size:24px;font-weight:800;color:#217346;font-family:monospace;margin-top:4px;">{{ $applicant->reg_no }}</div>
      </div>

      <table width="100%" cellpadding="7" cellspacing="0" style="font-size:13px;border-collapse:collapse;margin-bottom:22px;">
        <tr><td style="border-bottom:1px solid #e2e8f0;color:#64748b;width:42%;">Yayasan / Instansi</td><td style="border-bottom:1px solid #e2e8f0;font-weight:600;">{{ $institution?->name ?? '-' }}</td></tr>
        <tr><td style="border-bottom:1px solid #e2e8f0;color:#64748b;">Unit / Jenjang</td><td style="border-bottom:1px solid #e2e8f0;font-weight:600;">{{ $wave->unit?->name ?? '-' }} · {{ $wave->unit?->level_type ?? '-' }}</td></tr>
        <tr><td style="border-bottom:1px solid #e2e8f0;color:#64748b;">Periode / Gelombang</td><td style="border-bottom:1px solid #e2e8f0;font-weight:600;">{{ $wave->name }} · {{ $wave->academicYear?->name ?? '-' }}</td></tr>
        <tr><td style="border-bottom:1px solid #e2e8f0;color:#64748b;">Periode Pendaftaran</td><td style="border-bottom:1px solid #e2e8f0;">{{ $wave->start_date?->format('d M Y') ?? '-' }} s/d {{ $wave->end_date?->format('d M Y') ?? '-' }}</td></tr>
        <tr><td style="border-bottom:1px solid #e2e8f0;color:#64748b;">Status Registrasi</td><td style="border-bottom:1px solid #e2e8f0;font-weight:600;color:#0369a1;">{{ $applicant->status }}</td></tr>
      </table>

      @if(count($documents) > 0)
      <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#334155;margin-bottom:8px;">Status Persyaratan Berkas</div>
      <table width="100%" cellpadding="8" cellspacing="0" style="font-size:12px;border:1px solid #e2e8f0;border-collapse:collapse;margin-bottom:22px;">
        <thead><tr style="background:#f8fafc;"><th align="left" style="border-bottom:1px solid #e2e8f0;">Persyaratan</th><th align="left" style="border-bottom:1px solid #e2e8f0;">Status File</th></tr></thead>
        <tbody>@foreach($documents as $doc)<tr><td style="border-bottom:1px solid #f1f5f9;">{{ $doc['doc_name'] }}</td><td style="border-bottom:1px solid #f1f5f9;font-weight:600;color:{{ !empty($doc['file_path']) ? '#047857' : '#b45309' }};">{{ !empty($doc['file_path']) ? 'Sudah diupload' : 'Belum diupload' }}</td></tr>@endforeach</tbody>
      </table>
      @endif

      <div style="background:#eff6ff;border:1px solid #bfdbfe;padding:14px;margin-bottom:18px;font-size:12px;line-height:1.6;color:#1e3a8a;"><strong>Akun registrasi dan langkah berikutnya</strong><br>Gunakan akun login sementara di bawah ini untuk masuk ke sistem. Setelah bukti pembayaran dikonfirmasi panitia, jadwal tes dan informasi yang diizinkan akan tersedia di portal calon peserta didik.</div>
      @if($temporaryPassword)
      <div style="background:#fff7ed;border:1px solid #fed7aa;padding:14px;margin-bottom:18px;font-size:12px;line-height:1.6;color:#9a3412;"><strong>Akun login sementara</strong><br>Email: <strong>{{ $applicant->email }}</strong><br>Kata sandi sementara: <strong style="font-family:monospace;letter-spacing:.04em;">{{ $temporaryPassword }}</strong><br><span style="font-size:11px;">Segera login dan ganti kata sandi Anda setelah berhasil masuk.</span></div>
      @endif
      <p style="margin:0;font-size:12px;line-height:1.6;color:#64748b;">Jika masih ada berkas yang belum diupload, lengkapi melalui portal atau ikuti arahan panitia. Jadwal tes tidak ditampilkan sebelum tahap yang dipersyaratkan dikonfirmasi.</p>
    </td></tr>
    <tr><td align="center" style="padding:18px 26px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:11px;line-height:1.6;color:#64748b;text-align:center;"><strong style="color:#334155;">{{ $institution?->name ?? 'Instansi Pendidikan' }}</strong><br>{{ $wave->unit?->name ?? 'Unit Pendidikan' }} · {{ $wave->unit?->level_type ?? 'Jenjang Pendidikan' }} · Tahun Ajaran {{ $wave->academicYear?->name ?? '-' }}<br>@if($institution?->address){{ $institution->address }}<br>@endif @if($institution?->phone)Telp. {{ $institution->phone }} · @endif @if($institution?->email){{ $institution->email }}@endif</td></tr>
  </table>
</body>
</html>
