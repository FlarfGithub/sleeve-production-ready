<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmailVerificationMail extends Mailable implements \Illuminate\Contracts\Queue\ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $token
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Verifică adresa de email - Sleeve',
        );
    }

    public function content(): Content
    {
        $verificationUrl = rtrim(config('app.frontend_url'), '/').'/#verify-email?token='.$this->token;

        return new Content(
            view: 'emails.verify-email',
            with: [
                'user' => $this->user,
                'verificationUrl' => $verificationUrl,
                'expiresAt' => now()->addHours(24)->format('d.m.Y H:i'),
            ],
        );
    }
}
