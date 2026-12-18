<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Themes;
use App\Core\Validator;
use App\Core\View;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\AuthService;

final class ProfileController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly UserRepository $users,
        private readonly AuditLogger $audit,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->user();
        return Response::html($this->view->render('profile/index', [
            'title' => 'پروفایل کاربری',
            'user' => $user,
            'palettes' => Themes::all(),
        ]));
    }

    public function updateTheme(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::apiError('UNAUTHENTICATED', 'لطفاً ابتدا وارد شوید.', 401);
        }

        $mode = trim((string) $request->input('theme_mode', ''));
        $hasPalette = array_key_exists('theme_palette', $request->post());
        $paletteRaw = $hasPalette ? $request->input('theme_palette') : null;
        $palette = ($paletteRaw === null || $paletteRaw === '') ? null : trim((string) $paletteRaw);

        $errors = [];
        if (!Themes::isValidMode($mode)) {
            $errors['theme_mode'][] = 'حالت ظاهری معتبر نیست.';
        }
        if ($hasPalette && $palette !== null && !Themes::isValidPalette($palette)) {
            $errors['theme_palette'][] = 'پالت رنگی معتبر نیست.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->users->updateTheme((int) $user['id'], $mode, $palette, $hasPalette);
        $this->auth->flushCache();

        return Response::apiSuccess([
            'theme_mode' => $mode,
            'theme_palette' => $hasPalette ? $palette : $user['theme_palette'],
        ], 'تنظیمات ظاهری ذخیره شد.');
    }

    public function updateAppearance(Request $request): Response
    {
        $this->updateTheme($request);
        $this->session->flash('success', 'تنظیمات ظاهری شخصی شما ذخیره شد.');
        return Response::redirect($request->basePath() . '/profile', 302);
    }

    public function updatePassword(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect($request->basePath() . '/login', 302);
        }

        $current = (string) $request->input('current_password', '');
        $new = (string) $request->input('password', '');
        $confirm = (string) $request->input('password_confirmation', '');

        Validator::assert(
            ['current_password' => $current, 'password' => $new, 'password_confirmation' => $confirm],
            [
                'current_password' => 'required|max:128',
                'password' => 'required|min:8|max:128|confirmed',
            ],
            [
                'current_password' => 'رمز عبور فعلی',
                'password' => 'رمز عبور جدید',
            ]
        );

        if (!password_verify($current, (string) $user['password_hash'])) {
            throw new ValidationException(['current_password' => ['رمز عبور فعلی نادرست است.']]);
        }

        $this->users->updatePassword((int) $user['id'], password_hash($new, PASSWORD_DEFAULT));
        $this->audit->log($user, 'auth.password_changed', 'user', (int) $user['id'], null, null, $request);
        $this->session->regenerate();
        $this->session->flash('success', 'رمز عبور شما با موفقیت تغییر یافت.');

        return Response::redirect($request->basePath() . '/profile', 302);
    }
}
