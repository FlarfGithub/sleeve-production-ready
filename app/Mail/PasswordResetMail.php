<?php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordResetMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable;
    public function __construct(public string $email, public string $token) {}
    public function envelope(): Envelope {
        return new Envelope(subject:'Resetează parola - Sleeve');
    }
    public function content(): Content {
        return new Content(view:'emails.reset-password',with:['resetUrl'=>rtrim(config('app.frontend_url'),'/').'/#reset-password?token='.$this->token.'&email='.rawurlencode($this->email)]);
    }
}
