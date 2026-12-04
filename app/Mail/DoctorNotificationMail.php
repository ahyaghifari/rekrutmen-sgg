<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Pemberitahuan untuk pelamar dokter. Subjek dan isi disusun HRIS; portal hanya membungkusnya dengan tampilan email
 * rekrutmen yang sama dan tombol menuju Riwayat Lamaran.
 */
class DoctorNotificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $judul, public string $isi) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->judul);
    }

    public function content(): Content
    {
        // Tampilan email membaca $notification->subject, ->body, dan ->cta().
        $notification = new class($this->judul, $this->isi)
        {
            public function __construct(public string $subject, public string $body) {}

            public function cta(): array
            {
                return ['url' => route('dokter.riwayat'), 'label' => 'Buka Riwayat Lamaran'];
            }
        };

        return new Content(view: 'mail.applicant-notification', text: 'mail.applicant-notification-text', with: ['notification' => $notification]);
    }
}
