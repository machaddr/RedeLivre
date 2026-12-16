<?php

namespace RedeLivre\Controllers;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\UserRepository;
use RedeLivre\Support\Timezones;

final class AuthController extends Controller
{
    private UserRepository $users;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->users = new UserRepository($this->app->db());
    }

    public function showLogin(Request $request, array $params = []): Response
    {
        return $this->view('auth/login', [
            'flashError' => $this->app->session()->getFlash('error'),
            'flashSuccess' => $this->app->session()->getFlash('success'),
        ]);
    }

    public function login(Request $request, array $params = []): Response
    {
        if (!$request->isPost()) {
            return $this->redirect('/login');
        }

        if (!$this->validateCsrf($request)) {
            return $this->redirect('/login');
        }

        $identifier = (string)$request->input('identifier', '');
        $password = (string)$request->input('password', '');

        if ($identifier === '' || $password === '') {
            $this->app->session()->flash('error', 'Please provide both username/email and password.');
            return $this->redirect('/login');
        }

        $success = $this->app->auth()->attempt($identifier, $password);
        if (!$success) {
            $this->app->session()->flash('error', 'Unable to sign in with the provided credentials.');
            return $this->redirect('/login');
        }

        $this->app->session()->flash('success', 'Welcome back to Rede Livre.');
        return $this->redirect('/');
    }

    public function showRegister(Request $request, array $params = []): Response
    {
        return $this->view('auth/register', [
            'flashError' => $this->app->session()->getFlash('error'),
            'flashSuccess' => $this->app->session()->getFlash('success'),
        ]);
    }

    public function register(Request $request, array $params = []): Response
    {
        if (!$request->isPost()) {
            return $this->redirect('/register');
        }

        if (!$this->validateCsrf($request)) {
            return $this->redirect('/register');
        }

        $username = strtolower((string)$request->input('username', ''));
        $email = strtolower((string)$request->input('email', ''));
        $displayName = (string)$request->input('display_name', '');
        $password = (string)$request->input('password', '');
        $passwordConfirmation = (string)$request->input('password_confirmation', '');

        if (!preg_match('/^[a-z0-9_]{3,30}$/', $username)) {
            $this->app->session()->flash('error', 'The username must be 3-30 characters long and contain only lowercase letters, numbers, or underscores.');
            return $this->redirect('/register');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->app->session()->flash('error', 'Please provide a valid email address.');
            return $this->redirect('/register');
        }

        if ($displayName === '' || mb_strlen($displayName) > 100) {
            $this->app->session()->flash('error', 'Display name is required and must be at most 100 characters.');
            return $this->redirect('/register');
        }

        if ($password === '' || $password !== $passwordConfirmation || strlen($password) < 12) {
            $this->app->session()->flash('error', 'Passwords must match and contain at least 12 characters.');
            return $this->redirect('/register');
        }

        if ($this->users->findByUsername($username)) {
            $this->app->session()->flash('error', 'This username is already in use.');
            return $this->redirect('/register');
        }

        if ($this->users->findByEmail($email)) {
            $this->app->session()->flash('error', 'This email address is already registered.');
            return $this->redirect('/register');
        }

        $hash = $this->app->passwords()->hash($password);
        $nodeId = (string)$this->app->config('federation.node_id', 'rede-node');

        $defaultTimezone = (string)$this->app->config('app.default_timezone', 'UTC');
        if (!Timezones::isValid($defaultTimezone)) {
            $defaultTimezone = 'UTC';
        }

        $defaultLocale = $this->app->translator()->locale();
        $userId = $this->users->create($username, $email, $displayName, $hash, $nodeId, $defaultTimezone, $defaultLocale);
        $this->app->audit()->log($userId, 'user.register', ['username' => $username]);

        $this->app->session()->flash('success', 'Account created. You can now sign in.');
        return $this->redirect('/login');
    }

    public function logout(Request $request, array $params = []): Response
    {
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/');
        }
        $this->app->auth()->logout();
        $this->app->session()->flash('success', 'You have been signed out.');
        return $this->redirect('/');
    }
}
