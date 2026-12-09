<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code,
        public string $purpose,
        public int $expiresInMinutes = 10
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->purpose === 'password_reset'
            ? 'Your MedSerd Password Reset Code'
            : 'Verify Your MedSerd Email Address';

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            htmlString: "
                <div style='font-family: sans-serif; max-width: 480px; margin: auto; padding: 24px;'>
                    <h2 style='color: #111827;'>MedSerd Verification</h2>
                    <p>Use the one-time code below to continue. It expires in <strong>{$this->expiresInMinutes} minutes</strong>.</p>
                    <div style='font-size: 32px; font-weight: bold; letter-spacing: 6px; padding: 16px; background: #f3f4f6; text-align: center; border-radius: 8px; margin: 20px 0;'>
                        {$this->code}
                    </div>
                    <p style='color: #6b7280; font-size: 13px;'>If you did not request this code, you can safely ignore this email.</p>
                </div>
            "
        );
    }
}