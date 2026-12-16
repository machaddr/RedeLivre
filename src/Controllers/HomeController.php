<?php

namespace RedeLivre\Controllers;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\PostMediaRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\NewsletterRepository;
use RedeLivre\Models\NewsletterInbox;
use RedeLivre\Models\PublicDirectoryRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Support\Reactions;
use RedeLivre\Support\SpaceAccess;

final class HomeController extends Controller
{
    private PostRepository $posts;
    private SpaceRepository $spaces;
    private PostMediaRepository $media;
    private NewsletterRepository $newsletters;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->posts = new PostRepository($this->app->db());
        $this->spaces = new SpaceRepository($this->app->db());
        $this->media = new PostMediaRepository($this->app->db());
        $this->newsletters = new NewsletterRepository($this->app->db());
    }

    public function index(Request $request, array $params = []): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser) {
            $directory = new PublicDirectoryRepository($this->app->db());
            return $this->view('welcome', [
                'topics' => $directory->frontPageTopics(),
                'editions' => $directory->latestEditions(3),
                'forums' => $directory->activeSpaces(5),
            ]);
        }

        $viewerId = (int)$authUser['id'];
        $spaces = $this->spaces->listPublic(10, $viewerId);
        $sidebarNewsletters = $this->newsletters->listPublic(10, $viewerId);
        $requested = $request->query('tab');
        $tab = $requested === 'followers' ? 'following' : $requested;
        $automatic = !in_array($tab, ['following', 'spaces', 'newsletters', 'recent'], true);
        $items = [];
        $inbox = null;
        $following = [];

        // Only fetch subsequent feeds for a visitor without a populated default tab.
        if ($automatic || $tab === 'following' || $tab === 'recent') {
            $following = SpaceAccess::visiblePosts($authUser, $this->posts->listFollowedFeed($viewerId, 25), $this->spaces);
            if ($automatic || $tab === 'following') {
                $items = $following;
                $tab = 'following';
            }
        }
        if (($automatic && !$items) || $tab === 'spaces') {
            $items = SpaceAccess::visiblePosts($authUser, $this->posts->listFollowedSpacesFeed($viewerId, 25), $this->spaces);
            $tab = 'spaces';
        }
        if (($automatic && !$items) || $tab === 'recent') {
            $recent = SpaceAccess::visiblePosts($authUser, $this->posts->listRecent(25), $this->spaces);
            $alreadyFollowing = array_column($following, 'id');
            $items = array_filter($recent, static fn(array $post) => !in_array($post['id'], $alreadyFollowing, true));
            $tab = 'recent';
        }
        if ($tab === 'newsletters') {
            $inbox = (new NewsletterInbox($this->app->db()))->page($viewerId, NewsletterInbox::filters($request));
        }

        $allPostIds = array_unique(array_map('intval', array_column($items, 'id')));
        $reactionSummaries = $this->posts->getReactionSummaries($allPostIds);
        $userReactions = $this->posts->getUserReactions($allPostIds, $viewerId);
        $mediaAttachments = $this->media->listForPosts($allPostIds);
        $boostCounts = $this->posts->getBoostCounts($allPostIds);
        $userBoosts = $this->posts->getUserBoostMap($allPostIds, $viewerId);

        return $this->view('home', [
            'feedItems' => $items,
            'activeFeedTab' => $tab,
            'spaces' => $spaces,
            'sidebarNewsletters' => $sidebarNewsletters,
            'inbox' => $inbox,
            'reactionSummaries' => $reactionSummaries,
            'userReactions' => $userReactions,
            'mediaAttachments' => $mediaAttachments,
            'boostCounts' => $boostCounts,
            'userBoosts' => $userBoosts,
            'availableReactions' => Reactions::all(),
            'authUser' => $authUser,
            'flashSuccess' => $this->app->session()->getFlash('success'),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function discussions(Request $request): Response
    {
        $page = min(1000000, max(1, (int)$request->query('page', 1)));
        $pageSize = 20;
        $directory = new PublicDirectoryRepository($this->app->db());
        $topics = $directory->topics($pageSize + 1, ($page - 1) * $pageSize, $this->app->auth()->id());
        return $this->view('discussions', [
            'title' => __t('directory.discussions', 'All discussions'),
            'topics' => array_slice($topics, 0, $pageSize),
            'currentPage' => $page,
            'hasNext' => count($topics) > $pageSize,
        ]);
    }

    public function about(Request $request): Response
    {
        return $this->view('about', ['title' => __t('nav.about', 'About') . ' · ' . config('app.name')]);
    }

    public function language(Request $request): Response
    {
        if (!$this->validateCsrf($request)) {
            return $this->redirect('/');
        }
        $code = (string)$request->input('locale', '');
        if (!$this->app->auth()->check() && $this->app->translator()->hasLocale($code)) {
            $this->app->session()->set('guest_locale', $code);
        }
        return $this->redirect((string)$request->input('return_to', '/'));
    }

    public function credits(Request $request): Response
    {
        $composer = json_decode(file_get_contents(base_path('composer.lock')), true, flags: JSON_THROW_ON_ERROR);
        $android = json_decode(file_get_contents(base_path('config/credits.json')), true, flags: JSON_THROW_ON_ERROR);
        return $this->view('credits', ['packages' => $composer['packages'], 'android' => $android]);
    }
}
