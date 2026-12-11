<?php
namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

// A system-generated temporary password: sent when staff create an account
// or reset someone's password. The person must choose their own at sign-in.
class TemporaryPasswordMail extends Mailable {
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
        public string $expires,
        public string $by,
        public bool $isReset,
        public string $loginUrl,
    ) {}

    public function envelope(): Envelope {
        return new Envelope(subject: $this->isReset ? 'Your ThesisGuard password was reset' : 'Your ThesisGuard account is ready');
    }

    public function content(): Content {
        return new Content(view: 'emails.temporary-password');
    }
}
