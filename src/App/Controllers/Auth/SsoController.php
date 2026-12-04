<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Services\Auth\AuthService;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\Client\HttpClientInterface;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class SsoController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly AuthService $authService,
        private readonly HttpClientInterface $http,
        private readonly bool $ssoEnabled,
        private readonly string $ssoBaseUrl,
        private readonly string $ssoServiceUrl,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function redirectToSso(Request $request): Response
    {
        if (!$this->ssoEnabled) {
            $this->flash->warning('SSO UI belum diaktifkan oleh Admin sistem.');

            return $this->redirect('/login');
        }

        $url = rtrim($this->ssoBaseUrl, '/') . '/login?service=' . urlencode($this->ssoServiceUrl);

        return new Response('', 302, ['Location' => $url]);
    }

    public function callback(Request $request): Response
    {
        if (!$this->ssoEnabled) {
            return $this->redirect('/login');
        }

        $ticket = is_string($request->query('ticket')) ? trim($request->query('ticket')) : '';
        if ($ticket === '') {
            $this->flash->error('Tiket SSO UI tidak ditemukan.');

            return $this->redirect('/login');
        }

        $validateUrl = rtrim($this->ssoBaseUrl, '/') . '/serviceValidate?service=' . urlencode($this->ssoServiceUrl) . '&ticket=' . urlencode($ticket);
        try {
            $resp = $this->http->get($validateUrl, [], 5);
        } catch (\Throwable) {
            $this->flash->error('Gagal menghubungi server SSO UI.');

            return $this->redirect('/login');
        }

        if (!$resp->isSuccessful() || !str_contains($resp->body, 'authenticationSuccess')) {
            $this->flash->error('Autentikasi SSO UI ditolak.');

            return $this->redirect('/login');
        }

        $xml = @simplexml_load_string($resp->body);
        if ($xml === false) {
            $this->flash->error('Respons SSO UI tidak valid.');

            return $this->redirect('/login');
        }

        $ns = $xml->children('http://www.yale.edu/tp/cas');
        $success = $ns->authenticationSuccess ?? null;
        if ($success === null) {
            $this->flash->error('Autentikasi SSO UI gagal.');

            return $this->redirect('/login');
        }

        $ssoUser = trim((string) ($success->user ?? ''));
        $attrs = $success->attributes ?? null;
        $email = $attrs !== null && isset($attrs->email) ? trim((string) $attrs->email) : ($ssoUser . '@ui.ac.id');
        $nip = $attrs !== null && isset($attrs->nip) ? trim((string) $attrs->nip) : null;

        $result = $this->authService->loginFromSso($email, $nip, $ssoUser, $request->ip(), $request->userAgent());
        if (!$result['ok']) {
            $this->flash->error((string) ($result['error'] ?? 'Login SSO gagal.'));

            return $this->redirect('/login');
        }

        return $this->redirect((string) ($result['redirect'] ?? '/'));
    }
}
