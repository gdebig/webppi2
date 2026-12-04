<?php

declare(strict_types=1);

namespace Core\View;

use RuntimeException;

final class View
{
    private static ?self $instance = null;

    /** @var array<string, mixed> */
    private array $shared = [];

    /** @var array<string, string> */
    private array $sections = [];

    private ?string $currentSection = null;
    private ?string $layout = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $viteManifest = null;

    /** @var array<string, array<string, string>> */
    private array $translations = [];

    private string $csrfToken = '';

    public function __construct(
        private readonly string $viewsDir,
        private readonly string $langDir,
        private readonly string $publicDir,
    ) {
        self::$instance = $this;
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            throw new RuntimeException('View engine belum diinisialisasi.');
        }

        return self::$instance;
    }

    public function setCsrfToken(string $token): void
    {
        $this->csrfToken = $token;
    }

    public static function getCsrfToken(): string
    {
        return self::$instance !== null ? self::$instance->csrfToken : '';
    }

    /**
     * @param array<string, mixed> $data
     */
    public function share(array $data): void
    {
        foreach ($data as $key => $value) {
            $this->shared[$key] = $value;
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        $this->sections = [];
        $this->currentSection = null;
        $this->layout = null;

        $content = $this->renderFile($template, array_merge($this->shared, $data));
        $layoutName = $this->getPendingLayout();

        if ($layoutName !== null) {
            $this->layout = null;
            if (!array_key_exists('content', $this->sections)) {
                $this->sections['content'] = $content;
            }

            return $this->renderFile($layoutName, array_merge($this->shared, $data));
        }

        return $content;
    }

    private function getPendingLayout(): ?string
    {
        return $this->layout;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function renderPartial(string $template, array $data = []): string
    {
        $view = self::instance();

        return $view->renderFile($template, array_merge($view->shared, $data));
    }

    public function extend(string $layout): void
    {
        $this->layout = $layout;
    }

    public function startSection(string $name): void
    {
        $this->currentSection = $name;
        ob_start();
    }

    public function endSection(): void
    {
        if ($this->currentSection === null) {
            return;
        }
        $content = ob_get_clean();
        $this->sections[$this->currentSection] = is_string($content) ? $content : '';
        $this->currentSection = null;
    }

    public function yieldSection(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    /**
     * @param array<string, scalar> $replace
     */
    public static function translate(string $key, array $replace = []): string
    {
        $view = self::$instance;
        if ($view === null) {
            return $key;
        }

        $parts = explode('.', $key, 2);
        $file = $parts[0];
        $item = $parts[1] ?? '';

        if (!isset($view->translations[$file])) {
            $path = $view->langDir . DIRECTORY_SEPARATOR . $file . '.php';
            if (is_file($path)) {
                $loaded = require $path;
                $view->translations[$file] = is_array($loaded) ? $loaded : [];
            } else {
                $view->translations[$file] = [];
            }
        }

        $text = $view->translations[$file][$item] ?? $key;
        foreach ($replace as $placeholder => $val) {
            $text = str_replace(':' . $placeholder, (string) $val, $text);
        }

        return $text;
    }

    public static function viteTag(string $entry): string
    {
        $view = self::$instance;
        if ($view === null) {
            return '';
        }

        $manifestPath = $view->publicDir . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'manifest.json';
        if ($view->viteManifest === null && is_file($manifestPath)) {
            $raw = file_get_contents($manifestPath);
            if (is_string($raw)) {
                try {
                    $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                    $view->viteManifest = is_array($decoded) ? $decoded : [];
                } catch (\JsonException) {
                    $view->viteManifest = [];
                }
            }
        }

        $assetUrl = static function (string $relPath, ?string $minRelPath = null) use ($view): string {
            $chosen = $relPath;
            $full = $view->publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($relPath, '/'));
            $rawMtime = is_file($full) ? (int) filemtime($full) : 0;

            if ($minRelPath !== null) {
                $minFull = $view->publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($minRelPath, '/'));
                $minMtime = is_file($minFull) ? (int) filemtime($minFull) : 0;
                if ($minMtime > 0 && $minMtime >= $rawMtime) {
                    $chosen = $minRelPath;
                    $rawMtime = $minMtime;
                }
            }

            return $rawMtime > 0 ? $chosen . '?v=' . $rawMtime : $chosen;
        };

        $summernoteVendorScripts = [
            '<script defer src="' . e($assetUrl('/assets/vendor/jquery/jquery.min.js')) . '"></script>',
            '<script defer src="' . e($assetUrl('/assets/vendor/summernote/summernote-lite.min.js')) . '"></script>',
            '<script defer src="' . e($assetUrl('/assets/vendor/summernote/lang/summernote-id-ID.min.js')) . '"></script>',
        ];

        if ($view->viteManifest !== null && isset($view->viteManifest[$entry])) {
            $item = $view->viteManifest[$entry];
            $tags = $entry === 'resources/js/summernote-init.js' ? $summernoteVendorScripts : [];
            if (isset($item['css']) && is_array($item['css'])) {
                foreach ($item['css'] as $cssFile) {
                    if (is_string($cssFile)) {
                        $tags[] = '<link rel="stylesheet" href="/build/' . e($cssFile) . '">';
                    }
                }
            }
            if (isset($item['file']) && is_string($item['file'])) {
                if (str_ends_with($item['file'], '.css')) {
                    $tags[] = '<link rel="stylesheet" href="/build/' . e($item['file']) . '">';
                } else {
                    $tags[] = '<script type="module" src="/build/' . e($item['file']) . '"></script>';
                }
            }

            return implode("\n", $tags);
        }

        // Fallback lokal saat Vite belum dibundel (tetap origin 'self', tanpa CDN, pilih .min bila mutakhir + cache-busting filemtime)
        $fallbackMap = [
            'resources/scss/app.scss' => '<link rel="stylesheet" href="' . e($assetUrl('/assets/css/fair2.css', '/assets/css/fair2.min.css')) . '">',
            'resources/scss/summernote.css' => '<link rel="stylesheet" href="' . e($assetUrl('/assets/vendor/summernote/summernote-lite.min.css')) . '">',
            'resources/js/app.js' => '<script type="module" src="' . e($assetUrl('/assets/js/app.js', '/assets/js/app.min.js')) . '"></script>',
            'resources/js/scoring.js' => '<script type="module" src="' . e($assetUrl('/assets/js/scoring.js', '/assets/js/scoring.min.js')) . '"></script>',
            'resources/js/summernote-init.js' => implode("\n", [
                ...$summernoteVendorScripts,
                '<script type="module" src="' . e($assetUrl('/assets/js/summernote-init.js', '/assets/js/summernote-init.min.js')) . '"></script>',
            ]),
            'resources/js/filters.js' => '<script type="module" src="' . e($assetUrl('/assets/js/filters.js', '/assets/js/filters.min.js')) . '"></script>',
            'resources/js/data-table.js' => '<script type="module" src="' . e($assetUrl('/assets/js/data-table.js', '/assets/js/data-table.min.js')) . '"></script>',
        ];

        return $fallbackMap[$entry] ?? '';
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(string $template, array $data): string
    {
        $clean = str_replace(['..', '\\'], ['', '/'], ltrim($template, '/'));
        if (preg_match('/^[a-zA-Z0-9_\/-]+$/', $clean) !== 1) {
            throw new RuntimeException('Nama template tidak valid: ' . $template);
        }

        $path = $this->viewsDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean) . '.php';
        if (!is_file($path)) {
            throw new RuntimeException('Template view tidak ditemukan: ' . $clean);
        }

        $view = $this;
        $renderClosure = static function (string $__path, array $__data, View $view): string {
            foreach ($__data as $__k => $__v) {
                if ($__k !== '__path' && $__k !== '__data' && $__k !== 'view' && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $__k) === 1) {
                    ${$__k} = $__v;
                }
            }
            ob_start();
            require $__path;
            $out = ob_get_clean();

            return is_string($out) ? $out : '';
        };

        return $renderClosure($path, $data, $view);
    }
}
