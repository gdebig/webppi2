<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\FileRepository;
use App\Services\Audit\AuditLogger;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\RateLimiter;
use Core\Session\Flash;
use Core\Storage\PrivateStorage;
use Core\Validation\Validator;
use Core\View\View;

/**
 * Satu-satunya jalan membuka berkas unggahan (SECURITY.md 8.3).
 * Berkas tidak ada atau tidak berhak -> selalu 404 agar keberadaan berkas tidak bocor.
 */
final class FileController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly FileRepository $files,
        private readonly PrivateStorage $storage,
        private readonly RateLimiter $rateLimiter,
        private readonly AuditLogger $audit,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function show(Request $request, string $publicId): Response
    {
        return $this->serve($request, $publicId, false);
    }

    public function download(Request $request, string $publicId): Response
    {
        return $this->serve($request, $publicId, true);
    }

    private function serve(Request $request, string $publicId, bool $forceDownload): Response
    {
        $userId = $this->auth->id();
        $rateKey = 'file_dl:' . ($userId ?? 0);
        if ($this->rateLimiter->tooManyAttempts($rateKey, 60)) {
            throw new HttpException(429, 'Terlalu banyak unduhan berkas. Coba lagi nanti.');
        }
        $this->rateLimiter->hit($rateKey, 60, 60, 0);

        $file = $this->files->findByPublicId($publicId);
        if ($file === null || !$this->gate->allows('file', 'download', $file)) {
            throw new HttpException(404, 'Berkas tidak ditemukan.');
        }

        $safePath = $this->storage->resolveSafePath((string) $file['stored_path']);
        if ($safePath === null) {
            throw new HttpException(404, 'Berkas tidak ditemukan.');
        }

        $bytes = file_get_contents($safePath);
        if (!is_string($bytes)) {
            throw new HttpException(404, 'Berkas tidak ditemukan.');
        }

        $this->audit->log(
            'file.accessed',
            'files',
            (int) $file['id'],
            null,
            ['public_id' => $publicId, 'download' => $forceDownload],
            $request->ip(),
            $request->userAgent()
        );

        $disposition = $forceDownload ? 'attachment' : 'inline';
        $safeFilename = str_replace(['"', '\\', "\r", "\n"], '', (string) $file['original_name']);

        return new Response($bytes, 200, [
            'Content-Type' => (string) $file['mime'],
            'Content-Disposition' => sprintf('%s; filename="%s"', $disposition, $safeFilename),
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
