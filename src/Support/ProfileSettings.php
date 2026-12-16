<?php

declare(strict_types=1);

namespace RedeLivre\Support;

final class ProfileSettings
{
    /** Column names are kept in a closed list shared by the web and API. */
    public const ALERTS = [
        'notify_chat_messages', 'notify_space_posts', 'notify_comments', 'notify_followed_users',
        'notify_reactions', 'notify_mentions', 'notify_new_followers', 'notify_newsletters', 'keep_notifications',
    ];
    public const PRIVACY = ['require_follow_request', 'show_following', 'show_followers', 'show_followed_spaces'];

    public static function validHomepage(string $homepage): bool
    {
        return $homepage === '' || (strlen($homepage) <= 255
            && filter_var($homepage, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string)parse_url($homepage, PHP_URL_SCHEME)), ['http', 'https'], true));
    }

    public static function sections(): array
    {
        return [
            'profile' => ['user', __t('user.settings.section_profile', 'Profile')],
            'appearance' => ['application_view_list', __t('settings.appearance', 'Appearance')],
            'notifications' => ['bell', __t('user.settings.notifications.legend', 'Notifications')],
            'privacy' => ['key', __t('connections.privacy', 'Privacy')],
            'blocks' => ['group', __t('settings.blocks', 'Block list')],
            'password' => ['cog', __t('user.settings.password.title', 'Password')],
        ];
    }
}
