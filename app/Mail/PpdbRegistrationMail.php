<?php

namespace App\Mail;

use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\InstitutionProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PpdbRegistrationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public PpdbApplicant $applicant,
        public PpdbWave $wave,
        public array $documents = [],
        public ?string $temporaryPassword = null
    ) {
        $this->institution = InstitutionProfile::query()->first();
    }

    public ?InstitutionProfile $institution;

    public function envelope(): Envelope
    {
        $unitName = $this->wave->unit?->name ?? 'Sekolah';

        return new Envelope(
            subject: "[PPDB {$unitName}] Bukti Pendaftaran — {$this->applicant->reg_no}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.ppdb-registration',
        );
    }
}
