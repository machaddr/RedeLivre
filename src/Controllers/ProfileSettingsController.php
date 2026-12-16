<?php

declare(strict_types=1);

namespace RedeLivre\Controllers;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Models\UserRepository;
use RedeLivre\Support\ProfileSettings;
use RedeLivre\Support\Timezones;

final class ProfileSettingsController extends Controller
{
    private UserRepository $users;
    private SpaceRepository $spaces;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->users = new UserRepository($app->db());
        $this->spaces = new SpaceRepository($app->db());
    }

    public function showSettings(Request $request, array $params = []): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser) {
            return $this->redirect('/login');
        }

        $sections = ProfileSettings::sections();
        $section = $request->query('section', 'profile');
        if (!is_string($section) || !isset($sections[$section])) {
            return $this->redirect('/settings/profile');
        }
        $id = (int)$authUser['id'];
        return $this->view('users/settings', [
            'authUser' => $authUser,
            'profile' => $authUser,
            'title' => ($section === 'profile' ? '' : $sections[$section][1] . ' · ') . __t('user.settings.page_title', 'Profile settings'),
            'sections' => $sections,
            'section' => $section,
            'blockedList' => $section === 'blocks' ? $this->users->listBlockedUsers($id) : [],
            'blockedSpaces' => $section === 'blocks' ? $this->spaces->listBlockedSpaces($id) : [],
            'timezoneOptions' => $section === 'profile' ? Timezones::all() : [],
            'locales' => $this->app->translator()->supportedLocales(),
        ]);
    }

    public function updateProfile(Request $request, array $params = []): Response
    {
        $user = $this->app->auth()->user();
        if (!$user) {
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/settings/profile');
        }
        $section = $request->input('section', 'profile');
        $data = [];
        $replaced = [];
        $newUploads = [];
        $id = (int)$user['id'];
        if ($section === 'profile') {
            $name = trim((string)$request->input('display_name', ''));
            $bio = trim((string)$request->input('bio', ''));
            $tagline = trim((string)$request->input('profile_tagline', ''));
            $url = trim((string)$request->input('homepage_url', ''));
            $timezone = trim((string)$request->input('timezone', 'UTC'));
            $locale = strtolower(trim((string)$request->input('locale', '')));
            $error = match (true) {
                $name === '' || mb_strlen($name) > 100 => 'Enter a display name of up to 100 characters.',
                mb_strlen($bio) > 1200 => 'Bio must be at most 1200 characters.',
                mb_strlen($tagline) > 160 => 'Tagline must be at most 160 characters.',
                !ProfileSettings::validHomepage($url) => 'Enter a full website address starting with https:// or http://.',
                !Timezones::isValid($timezone) => 'Choose a time zone from the list.',
                $locale !== '' && !$this->app->translator()->hasLocale($locale) => 'Choose a supported language.',
                default => null,
            };
            if ($error) {
                $this->app->session()->flash('error', $error);
                return $this->redirect('/settings/profile');
            }
            $data = [
                'display_name' => $name, 'bio' => $bio === '' ? null : $bio,
                'profile_tagline' => $tagline === '' ? null : $tagline,
                'homepage_url' => $url ?: null, 'timezone' => $timezone, 'locale' => $locale ?: null,
            ];
        } elseif ($section === 'appearance') {
            $color = $request->input('profile_accent_color_clear') ? '' : (string)$request->input('profile_accent_color', '');
            $layout = $request->input('profile_layout', 'classic');
            if (($color !== '' && !preg_match('/^#[0-9a-f]{6}$/iD', $color))
                || !in_array($layout, ['classic', 'spotlight', 'magazine'], true)) {
                $this->app->session()->flash('error', 'Check the colour and layout you selected.');
                return $this->redirect('/settings/profile?section=appearance');
            }
            $data = ['profile_layout' => $layout, 'profile_accent_color' => $color === '' ? null : strtolower($color)];
            foreach (['profile_image' => 'profile_image_path', 'cover_image' => 'profile_cover_path'] as $input => $column) {
                $upload = $this->handleImageUpload($request->file($input), 'users');
                if (!$upload['ok']) {
                    foreach ($newUploads as $file) {
                        $this->removeUpload($file);
                    }
                    $this->app->session()->flash('error', $upload['message']);
                    return $this->redirect('/settings/profile?section=appearance');
                }
                if (!empty($upload['path'])) {
                    $newUploads[] = $data[$column] = $upload['path'];
                } elseif ($request->input($input === 'profile_image' ? 'remove_photo' : 'remove_cover')) {
                    $data[$column] = null;
                }
                if (array_key_exists($column, $data) && !empty($user[$column]) && $user[$column] !== $data[$column]) {
                    $replaced[] = $user[$column];
                }
            }
        } elseif ($section === 'notifications' || $section === 'privacy') {
            foreach ($section === 'notifications' ? ProfileSettings::ALERTS : ProfileSettings::PRIVACY as $field) {
                $data[$field] = $request->input($field) === '1';
            }
        } else {
            return $this->redirect('/settings/profile');
        }

        try {
            $this->users->updateProfile($id, $data);
        } catch (\Throwable $error) {
            foreach ($newUploads as $file) {
                $this->removeUpload($file);
            }
            throw $error;
        }
        foreach ($replaced as $file) {
            $this->removeUpload($file);
        }
        $this->app->audit()->log($id, 'user.update_profile', ['section' => $section]);
        $this->app->session()->flash('success', __t('settings.saved', 'Changes saved.'));
        return $this->redirect('/settings/profile?section=' . $section);
    }

    public function updateBlocks(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage blocked users.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/settings/profile?section=blocks');
        }

        $username = strtolower(ltrim(trim((string)$request->input('username', '')), '@'));
        $action = (string)$request->input('action', 'block');
        $returnPath = (string)$request->input('return_to', '/settings/profile?section=blocks');
        if (!preg_match('~^/chats/[A-Za-z0-9_-]+$~D', $returnPath)) {
            $returnPath = '/settings/profile?section=blocks';
        }

        if ($username === '') {
            $this->app->session()->flash('error', 'Enter a username to update your block list.');
            return $this->redirect($returnPath);
        }

        $authUser = $this->app->auth()->user();
        if (!$authUser) {
            $this->app->session()->flash('error', 'Your session has expired. Please sign in again.');
            return $this->redirect('/login');
        }
        $authId = (int)$authUser['id'];

        $target = $this->users->findByUsername($username);
        if (!$target) {
            $this->app->session()->flash('error', 'We could not find that user.');
            return $this->redirect($returnPath);
        }

        $targetId = (int)$target['id'];
        if ($targetId === $authId) {
            $this->app->session()->flash('error', 'You cannot block yourself.');
            return $this->redirect($returnPath);
        }

        if ($action === 'unblock') {
            if ($this->users->isBlocking($authId, $targetId)) {
                $this->users->unblockUser($authId, $targetId);
                $this->app->audit()->log($authId, 'user.blocklist.remove', ['target_user_id' => $targetId]);
                $this->app->session()->flash('success', 'User unblocked.');
            } else {
                $this->app->session()->flash('success', 'That user was not blocked.');
            }
        } else {
            $alreadyBlocked = $this->users->isBlocking($authId, $targetId);
            $this->users->blockUser($authId, $targetId);
            if ($alreadyBlocked) {
                $this->app->session()->flash('success', 'User is already blocked.');
            } else {
                $this->app->audit()->log($authId, 'user.blocklist.add', ['target_user_id' => $targetId]);
                $this->app->session()->flash('success', 'User blocked.');
            }
        }

        return $this->redirect($returnPath);
    }

    public function updatePassword(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to change your password.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/settings/profile?section=password');
        }

        $currentPassword = (string)$request->input('current_password', '');
        $newPassword = (string)$request->input('new_password', '');
        $confirmPassword = (string)$request->input('confirm_password', '');

        if ($newPassword === '' || $newPassword !== $confirmPassword || mb_strlen($newPassword) < 12 || strlen($newPassword) > 72) {
            $this->app->session()->flash('error', 'New passwords must match and contain at least 12 characters, up to 72 bytes.');
            return $this->redirect('/settings/profile?section=password');
        }

        $authUser = $this->app->auth()->user();
        if (!$authUser || !password_verify($currentPassword, $authUser['password_hash'])) {
            $this->app->session()->flash('error', 'Current password is incorrect.');
            return $this->redirect('/settings/profile?section=password');
        }

        $hash = $this->app->passwords()->hash($newPassword);
        $this->users->updatePassword((int)$authUser['id'], $hash);
        $this->app->session()->regenerate();
        $this->app->session()->flash('success', 'Password updated successfully.');
        $this->app->audit()->log((int)$authUser['id'], 'user.update_password', []);

        return $this->redirect('/settings/profile?section=password');
    }

    public function updateSpaceBlocks(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage blocked spaces.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/settings/profile?section=blocks');
        }

        $slug = strtolower(ltrim(trim((string)$request->input('space_slug', '')), '/'));
        $action = (string)$request->input('action', 'block');
        $returnPath = (string)$request->input('return_to', '/settings/profile?section=blocks');
        if ($returnPath === '' || !str_starts_with($returnPath, '/')) {
            $returnPath = '/settings/profile?section=blocks';
        }

        if ($slug === '') {
            $this->app->session()->flash('error', 'Enter a space slug to update your block list.');
            return $this->redirect($returnPath);
        }

        $authUser = $this->app->auth()->user();
        if (!$authUser) {
            $this->app->session()->flash('error', 'Your session has expired. Please sign in again.');
            return $this->redirect('/login');
        }
        $authId = (int)$authUser['id'];

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            $this->app->session()->flash('error', 'We could not find that space.');
            return $this->redirect($returnPath);
        }

        $spaceId = (int)$space['id'];

        if ($action === 'unblock') {
            if ($this->spaces->userHasBlockedSpace($authId, $spaceId)) {
                $this->spaces->unblockSpace($authId, $spaceId);
                $this->app->audit()->log($authId, 'user.space_blocklist.remove', ['space_id' => $spaceId]);
                $this->app->session()->flash('success', 'Space unblocked.');
            } else {
                $this->app->session()->flash('success', 'That space was not blocked.');
            }
        } else {
            if ($this->spaces->userHasBlockedSpace($authId, $spaceId)) {
                $this->app->session()->flash('success', 'Space is already blocked.');
            } else {
                $this->spaces->blockSpace($authId, $spaceId);
                $this->app->audit()->log($authId, 'user.space_blocklist.add', ['space_id' => $spaceId]);
                $this->app->session()->flash('success', 'Space blocked.');
            }
        }

        return $this->redirect($returnPath);
    }

}
