<?php
// app/Support/Phone/WhatsAppLink.php
namespace App\Support\Phone;

final class WhatsAppLink
{
    public static function for(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '977') && strlen($digits) >= 12) {
            $normalized = $digits;
        } elseif (strlen($digits) === 10) {
            $normalized = '977'.$digits;
        } else {
            return null;
        }

        return 'https://wa.me/'.$normalized;
    }
}
