<?php
declare(strict_types=1);

require_once CORE_PATH . '/Controller.php';
require_once CORE_PATH . '/Audit.php';

class AuthController extends Controller
{
    public function index(): void
    {
        $this->login();
    }

    public function login(): void
    {
        if (Auth::check()) {
            $this->redirect(BASE_URL . '/index.php?r=dashboard');
        }

        $this->view('auth', 'login', [
            'pageTitle' => 'Sign In',
            'error'     => null,
            'username'  => ''
        ], false);
    }

    public function authenticate(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . '/index.php?r=auth/login');
        }

        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $this->view('auth', 'login', [
                'pageTitle' => 'Sign In',
                'error'     => 'Enter your username and password.',
                'username'  => $username
            ], false);
            return;
        }

        if (Auth::login($username, $password)) {
            $user = Auth::user();
            $displayName = $user['full_name'] ?? $username;
            Audit::log(
                'USER_LOGIN',
                'users',
                Auth::id(),
                "Signed in as {$displayName} ({$username})"
            );
            $this->redirect(BASE_URL . '/index.php?r=dashboard');
        }

        $this->view('auth', 'login', [
            'pageTitle' => 'Sign In',
            'error'     => 'Invalid username or password.',
            'username'  => $username
        ], false);
    }

    public function logout(): void
    {
        if (Auth::check()) {
            $user = Auth::user();
            $username = $user['username'] ?? 'unknown';
            $displayName = $user['full_name'] ?? $username;
            Audit::log(
                'USER_LOGOUT',
                'users',
                Auth::id(),
                "Signed out: {$displayName} ({$username})"
            );
        }

        Auth::logout();
        $this->redirect(BASE_URL . '/index.php?r=auth/login');
    }
}
