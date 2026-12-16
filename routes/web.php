<?php

use RedeLivre\Controllers\AdminController;
use RedeLivre\Controllers\ReportController;
use RedeLivre\Controllers\AuthController;
use RedeLivre\Controllers\ChatController;
use RedeLivre\Controllers\DocumentController;
use RedeLivre\Controllers\ConnectionsController;
use RedeLivre\Controllers\ProfileSettingsController;
use RedeLivre\Controllers\HomeController;
use RedeLivre\Controllers\NotificationController;
use RedeLivre\Controllers\PostController;
use RedeLivre\Controllers\NewsletterController;
use RedeLivre\Controllers\SpaceController;
use RedeLivre\Controllers\SearchController;
use RedeLivre\Controllers\UserController;
use RedeLivre\Controllers\StatsController;

$router->get('/', HomeController::class . '@index');
$router->get('/discussions', HomeController::class . '@discussions');
$router->get('/about', HomeController::class . '@about');
$router->post('/language', HomeController::class . '@language');
$router->get('/credits', HomeController::class . '@credits');

$router->get('/admin/settings', AdminController::class . '@settings');
$router->get('/reports', ReportController::class . '@history');
$router->get('/reports/new', ReportController::class . '@create');
$router->post('/reports/{id}/updates', ReportController::class . '@update');
$router->post('/reports', ReportController::class . '@store');
$router->post('/admin/reports/{id}', ReportController::class . '@review');
$router->post('/admin/settings', AdminController::class . '@updateSettings');
$router->post('/admin/members/{id}/role', AdminController::class . '@role');
$router->post('/admin/spaces/{slug}/archive', AdminController::class . '@archiveSpace');
$router->post('/admin/newsletters/{slug}/delete', AdminController::class . '@deleteNewsletter');
$router->get('/admin/metrics-chart', AdminController::class . '@metricsChart');

$router->get('/search/mentions', SearchController::class . '@mentions');
$router->get('/search', SearchController::class . '@index');

$router->get('/login', AuthController::class . '@showLogin');
$router->post('/login', AuthController::class . '@login');
$router->get('/register', AuthController::class . '@showRegister');
$router->post('/register', AuthController::class . '@register');
$router->post('/logout', AuthController::class . '@logout');

$router->get('/spaces', SpaceController::class . '@index');
$router->get('/spaces/create', SpaceController::class . '@showCreate');
$router->post('/spaces', SpaceController::class . '@store');
$router->get('/spaces/{slug}/settings', SpaceController::class . '@settings');
$router->post('/spaces/{slug}/home', SpaceController::class . '@updateHome');
$router->post('/spaces/{slug}/administrators', SpaceController::class . '@updateAdministrators');
$router->post('/spaces/{slug}/members', SpaceController::class . '@updateMembers');
$router->post('/spaces/{slug}/folders', SpaceController::class . '@storeFolder');
$router->post('/spaces/{slug}/folders/{folder}/update', SpaceController::class . '@updateFolder');
$router->post('/spaces/{slug}/folders/{folder}/delete', SpaceController::class . '@deleteFolder');
$router->post('/spaces/{slug}/archive', SpaceController::class . '@updateArchive');
$router->post('/spaces/{slug}/delete', SpaceController::class . '@destroy');
$router->post('/spaces/{slug}/follow', SpaceController::class . '@follow');
$router->post('/spaces/{slug}/unfollow', SpaceController::class . '@unfollow');
$router->post('/spaces/{slug}/bans', SpaceController::class . '@updateBan');
$router->get('/spaces/{slug}/rss', SpaceController::class . '@rss');
$router->get('/spaces/{slug}', SpaceController::class . '@show');

$router->get('/chats', ChatController::class . '@index');
$router->get('/chats/create', ChatController::class . '@showCreate');
$router->post('/chats', ChatController::class . '@store');
$router->get('/chats/{id}/stream', ChatController::class . '@stream');
$router->get('/chats/{id}', ChatController::class . '@show');
$router->post('/chats/{id}/messages', ChatController::class . '@sendMessage');
$router->get('/chats/{id}/messages/{messageId}/attachment', DocumentController::class . '@message');
$router->post('/chats/{id}/close', ChatController::class . '@close');

$router->get('/posts/create', PostController::class . '@showCreate');
$router->post('/posts/preview', PostController::class . '@preview');
$router->post('/attachments/parts', DocumentController::class . '@part');
$router->post('/posts/preview-document', DocumentController::class . '@preview');
$router->get('/posts/{id}/document', DocumentController::class . '@read');
$router->post('/posts', PostController::class . '@store');
$router->get('/posts/{id}', PostController::class . '@show');
$router->get('/posts/{id}/edit', PostController::class . '@showEdit');
$router->post('/posts/{id}/edit', PostController::class . '@update');
$router->post('/posts/{id}/comments', PostController::class . '@comment');
$router->get('/posts/{id}/comments/{commentId}/attachment', DocumentController::class . '@comment');
$router->post('/posts/{id}/reactions', PostController::class . '@react');
$router->post('/posts/{id}/comments/{commentId}/reactions', PostController::class . '@reactComment');
$router->post('/posts/{id}/boost', PostController::class . '@boost');
$router->post('/posts/{id}/delete', PostController::class . '@destroy');
$router->post('/posts/{id}/moderate', PostController::class . '@moderate');

$router->get('/newsletters', NewsletterController::class . '@index');
$router->get('/newsletters/create', NewsletterController::class . '@showCreate');
$router->post('/newsletters', NewsletterController::class . '@store');
$router->get('/newsletters/{slug}/rss', NewsletterController::class . '@rss');
$router->get('/newsletters/{slug}/issues/create', NewsletterController::class . '@showCreateIssue');
$router->post('/newsletters/{slug}/issues', NewsletterController::class . '@storeIssue');
$router->get('/newsletters/{slug}/issues/{issue}/edit', NewsletterController::class . '@showEditIssue');
$router->post('/newsletters/{slug}/issues/{issue}', NewsletterController::class . '@updateIssue');
$router->get('/newsletters/{slug}/issues/{issue}', NewsletterController::class . '@showIssue');
$router->post('/newsletters/{slug}/subscribe', NewsletterController::class . '@subscribe');
$router->post('/newsletters/{slug}/read', NewsletterController::class . '@markRead');
$router->post('/newsletters/{slug}/unsubscribe', NewsletterController::class . '@unsubscribe');
$router->post('/newsletters/{slug}/delete', NewsletterController::class . '@destroy');
$router->post('/newsletters/{slug}/settings', NewsletterController::class . '@update');
$router->get('/newsletters/{slug}/subscribers.csv', NewsletterController::class . '@exportSubscribers');
$router->get('/newsletters/{slug}/admin/chart/{metric}', NewsletterController::class . '@adminChart');
$router->get('/newsletters/{slug}/admin', NewsletterController::class . '@admin');
$router->get('/newsletters/{slug}', NewsletterController::class . '@show');

$router->get('/users/{username}', UserController::class . '@show');
$router->get('/users/{username}/followers', ConnectionsController::class . '@followers');
$router->get('/users/{username}/following', ConnectionsController::class . '@following');
$router->get('/users/{username}/spaces', ConnectionsController::class . '@followedSpaces');
$router->post('/users/{username}/follow', UserController::class . '@follow');
$router->post('/users/{username}/unfollow', UserController::class . '@unfollow');
$router->post('/users/{username}/block', UserController::class . '@block');
$router->post('/follow-requests/{id}/accept', UserController::class . '@acceptFollowRequest');
$router->post('/follow-requests/{id}/decline', UserController::class . '@declineFollowRequest');
$router->get('/settings/profile', ProfileSettingsController::class . '@showSettings');
$router->post('/settings/profile', ProfileSettingsController::class . '@updateProfile');
$router->post('/settings/blocks', ProfileSettingsController::class . '@updateBlocks');
$router->post('/settings/space-blocks', ProfileSettingsController::class . '@updateSpaceBlocks');
$router->post('/settings/password', ProfileSettingsController::class . '@updatePassword');

$router->get('/notifications', NotificationController::class . '@index');
$router->get('/notifications/counts', NotificationController::class . '@counts');
$router->get('/notifications/snippet', NotificationController::class . '@snippet');
$router->post('/notifications/mark-all-read', NotificationController::class . '@markAllRead');
$router->post('/notifications/mark-item', NotificationController::class . '@markItem');
$router->get('/stats/chart/{metric}', StatsController::class . '@chart');
$router->get('/stats/export', StatsController::class . '@export');
$router->get('/stats', StatsController::class . '@index');

$router->post('/admin/federation/peers', AdminController::class . '@addFederationPeer');
$router->post('/admin/federation/peers/{id}/status', AdminController::class . '@updateFederationPeerStatus');
$router->post('/admin/instance-bans', AdminController::class . '@addInstanceBan');
$router->post('/admin/instance-bans/{id}/delete', AdminController::class . '@removeInstanceBan');

$router->get('/federation/manifest', AdminController::class . '@federationManifest');
$router->get('/federation/outbox', AdminController::class . '@federationOutbox');
$router->post('/federation/inbox', AdminController::class . '@federationInbox');
