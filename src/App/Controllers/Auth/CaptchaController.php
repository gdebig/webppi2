<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\Captcha;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class CaptchaController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly Captcha $captcha,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function image(Request $request): Response
    {
        $png = $this->captcha->renderPng();

        return new Response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Length' => (string) strlen($png),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
