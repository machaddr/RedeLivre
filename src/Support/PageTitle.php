<?php

declare(strict_types=1);

namespace RedeLivre\Support;

/** Keep the instance name and page label consistent in browser tabs and bookmarks. */
final class PageTitle
{
    public static function forPage(string $page, array $data, string $site): string
    {
        $profile = $data['profile'] ?? [];
        $newsletter = $data['newsletter']['title'] ?? __('newsletters.title');
        $space = $data['space']['name'] ?? __('nav.spaces');
        $feed = $data['activeFeedTab'] ?? 'recent';
        $heading = match ($page) {
            'welcome' => __('titles.welcome'),
            'home' => __('home.tabs.' . ($feed === 'following' ? 'followers' : $feed)),
            'about' => __('nav.about'),
            'credits' => __('about.credits'),
            'auth/login' => __('nav.sign_in'),
            'auth/register' => __('titles.register'),
            'discussions' => __('directory.discussions'),
            'search/index' => __('nav.search_label') . (!empty($data['query']) ? ' · ' . $data['query'] : ''),
            'chats/index' => __('nav.chats'),
            'chats/show', 'chats/stream' => ($data['chat']['title'] ?? '') . ' · ' . __('nav.chats'),
            'chats/create' => __('chats.create.title'),
            'users/show' => ($profile['display_name'] ?? '') . ' (@' . ($profile['username'] ?? '') . ')',
            'users/settings', 'users/connections' => $data['title'] ?? __('nav.profile'),
            'spaces/index' => __('nav.spaces'),
            'spaces/create' => __('titles.space'),
            'spaces/show' => $space . ' · ' . __('nav.spaces'),
            'spaces/settings' => $space . ' · ' . __('nav.settings'),
            'posts/show' => $data['post']['title'] ?? __('nav.home'),
            'posts/preserved' => $data['snapshot']['title'] ?? __('titles.saved'),
            'posts/edit' => __('common.edit') . ' · ' . ($data['post']['title'] ?? ''),
            'posts/create' => empty($data['quoteTarget']) ? __('posts.create.title') : __('boost.actions.repost') . ' · ' . $data['quoteTarget']['title'],
            'newsletters/index' => __('newsletters.title'),
            'newsletters/create' => __('newsletters.create.title'),
            'newsletters/show' => $newsletter,
            'newsletters/issue' => ($data['issue']['title'] ?? '') . ' · ' . $newsletter,
            'newsletters/create_issue' => __('newsletters.issue.create_title', ['title' => $newsletter]),
            'newsletters/edit_issue' => __('newsletters.issue.edit_title', ['title' => $newsletter]),
            'newsletters/admin' => $newsletter . ' · ' . __('nav.admin'),
            'notifications/index' => __('nav.notifications'),
            'stats/index' => __('titles.stats'),
            'reports/new' => __('reports.new'),
            'reports/history' => __('reports.history'),
            'admin/settings' => __('admin.settings.title'),
            'errors/404' => __('titles.missing'),
            'errors/500' => __('titles.error'),
            default => $data['title'] ?? '',
        };
        $heading = trim((string)preg_replace('/\s+/u', ' ', $heading));
        if ($heading === '' || $heading === $site) {
            return $site;
        }
        return $site . ' | ' . mb_strimwidth($heading, 0, 90, '…');
    }
}
