<?php

namespace App\Services;

class ChatShieldService
{
    /**
     * Sanitize message body to block off-platform communication and direct payments.
     */
    public function sanitize(string $text): string
    {
        // 1. Catch any generic 11-digit numbers (e.g., 08080080800, 07012345678)
        $text = preg_replace('/\b0\d{10}\b/', '[Contact Info Hidden for Safety]', $text);

        // 2. Mask International / Nigerian numbers with country code (e.g., +234..., 234...)
        $text = preg_replace('/\b(\+?234)?[789]\d{9}\b/', '[Contact Info Hidden for Safety]', $text);
        
        // 3. Mask digit groups separated by spaces, dashes, or dots (e.g., 080 3456 7890)
        $text = preg_replace('/\b(\d{3,4}[\s\.\-]?\d{3,4}[\s\.\-]?\d{3,4})\b/', '[Contact Info Hidden]', $text);

        // 4. Mask email addresses
        $text = preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '[Email Hidden]', $text);

        // 5. Filter restricted keywords and phrases hinting at off-platform deals or contact sharing
        $restrictedKeywords = [
            'whatsapp', 'wa.me', 'telegram', 'instagram @', 'ig:', 
            'transfer me', 'pay cash', 'account number', 'bank transfer', 
            'call me directly', 'my number', 'contact info', 'reach me on', 'chat me on'
        ];

        foreach ($restrictedKeywords as $word) {
            if (stripos($text, $word) !== false) {
                $text = str_ireplace($word, '[Restricted Term]', $text);
            }
        }

        return $text;
    }
}