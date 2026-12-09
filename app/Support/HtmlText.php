<?php

namespace App\Support;

/**
 * Konversi HTML ke teks polos dengan menjaga batas blok (<br>, </p>, </div>, </li>, </h1-6>)
 * agar kata antar-blok tidak menyatu saat strip_tags dijalankan.
 */
class HtmlText
{
    public static function toPlainText(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $text = preg_replace('/<(?:br|\/p|\/div|\/li|\/h[1-6])\s*\/?>/i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
