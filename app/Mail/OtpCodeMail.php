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
            ? 'Your Medserd Password Reset Code'
            : 'Your Medserd Verification Code';

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->buildHtml()
        );
    }

    private function buildHtml(): string
    {
        $heading = $this->purpose === 'password_reset'
            ? 'Reset your Medserd password'
            : 'Verify your Medserd email';

        $intro = $this->purpose === 'password_reset'
            ? 'Use the 6-digit code below to reset your password:'
            : 'Use the 6-digit code below to verify your account:';

        return <<<HTML
        <div style="font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto; padding: 24px; color: #0f172a;">
            <h2 style="margin: 0 0 12px;">{$heading}</h2>
            <p style="margin: 0 0 20px; color: #475569; font-size: 14px;">{$intro}</p>
            <div style="font-size: 32px; font-weight: 800; letter-spacing: 8px; background: #f0fdf9; border: 1px solid #bbf7d0; border-radius: 12px; padding: 16px; text-align: center; color: #065f46;">
                {$this->code}
            </div>
            <p style="margin: 20px 0 0; color: #64748b; font-size: 12px;">
                This code expires in {$this->expiresInMinutes} minutes. If you did not request this, ignore this email.
            </p>
        </div>
        HTML;
    }
}