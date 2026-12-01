<?php
declare(strict_types=1);

final class AuthController
{
    public static function login(): void
    {
        if (Auth::user()) {
            redirect_to('dashboard');
        }
        $error = null;
        $username = '';
        if (is_post()) {
            $username = post_string('username');
            $result = Auth::attempt($username, post_raw('password'), client_ip());
            if ($result['ok']) {
                redirect_to('dashboard');
            }
            $error = $result['message'];
        }
        render_login([
            'page_title' => '登录 · ' . app_name(),
            'error' => $error,
            'username' => $username,
        ]);
    }

    public static function logout(): void
    {
        Auth::requireLogin();
        audit('退出登录', (string) (Auth::user()['username'] ?? ''));
        Auth::logout();
        redirect_to('login');
    }
}
