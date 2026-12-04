<?php

declare(strict_types=1);

namespace Core\Security;

use HTMLPurifier;
use HTMLPurifier_Config;

final class HtmlSanitizer
{
    private HTMLPurifier $purifier;

    public function __construct(?string $cacheDir = null)
    {
        $config = HTMLPurifier_Config::createDefault();
        if ($cacheDir !== null) {
            if (!is_dir($cacheDir)) {
                mkdir($cacheDir, 0750, true);
            }
            $config->set('Cache.SerializerPath', $cacheDir);
        } else {
            $config->set('Cache.DefinitionImpl', null);
        }

        // Profil `fair` sesuai SECURITY.md bagian 5
        $config->set('HTML.Allowed', 'p,br,b,strong,i,em,u,ul,ol,li,a[href],table,thead,tbody,tr,th,td,blockquote');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true]);
        $config->set('HTML.Nofollow', false);
        $config->set('HTML.TargetNoopener', true);
        $config->set('HTML.TargetNoreferrer', true);
        $config->set('Attr.AllowedFrameTargets', []);
        $config->set('CSS.AllowedProperties', []);
        $config->set('AutoFormat.RemoveEmpty', false);

        $this->purifier = new HTMLPurifier($config);
    }

    /**
     * Membersihkan HTML dari Summernote, menambahkan rel="noopener noreferrer" pada tautan,
     * dan menghasilkan salinan teks polos untuk pencarian/ekspor.
     *
     * @return array{html: string, text: string}
     */
    public function sanitize(?string $rawHtml): array
    {
        if ($rawHtml === null || trim($rawHtml) === '') {
            return ['html' => '', 'text' => ''];
        }

        $clean = $this->purifier->purify($rawHtml);
        // Pastikan setiap tag <a href=...> memiliki rel="noopener noreferrer"
        $clean = (string) preg_replace_callback(
            '/<a\b([^>]*)>/i',
            static function (array $m): string {
                $attrs = $m[1];
                if (preg_match('/\brel\s*=/i', $attrs) === 1) {
                    $attrs = (string) preg_replace('/\brel\s*=\s*"[^"]*"/i', 'rel="noopener noreferrer"', $attrs);
                } else {
                    $attrs .= ' rel="noopener noreferrer"';
                }

                return '<a' . $attrs . '>';
            },
            $clean
        );

        $decodedText = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalizedText = trim((string) preg_replace('/[ \t]+/', ' ', $decodedText));

        return [
            'html' => $clean,
            'text' => $normalizedText,
        ];
    }
}
