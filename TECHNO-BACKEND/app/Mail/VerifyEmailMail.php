<?php
namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class VerifyEmailMail extends Mailable {
    public function __construct(public string $name, public string $url, public int $hours) {}

    public function envelope(): Envelope {
        return new Envelope(subject: 'Verify your ThesisGuard email address');
    }

    public function content(): Content {
        return new Content(view: 'emails.verify-email');
    }
}
