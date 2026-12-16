<?php use RedeLivre\Support\Ui; ?>
<section class="chat-index board" data-more="<?= e(__('chats.index.more')) ?>" data-less="<?= e(__('chats.index.less')) ?>" >
    <header class="board-bar">
        <h1><?= Ui::silk('comments') ?><?= e(__t('chats.index.title', 'Your chats')) ?></h1>
        <a href="/chats/create"><?= Ui::silk('pencil') ?><?= e(__t('chats.index.new_chat', 'New chat')) ?></a>
    </header>
    <?php if (empty($chats)): ?>
        <p class="board-empty"><?= e(__t('chats.index.empty', 'No chats yet. Create one to send your first message.')) ?></p>
    <?php else: ?>
        <ul class="chat-list">
            <?php foreach ($chats as $chat): ?>
                <?php
                $chatId = (int)$chat['id'];
                $chatPublicId = (string)($chat['public_id'] ?? $chatId);
                $participantList = $chatParticipants[$chatId] ?? [];
                $authId = $authUser['id'] ?? null;
                $otherParticipants = array_filter($participantList, static fn ($participant) => (int)$participant['id'] !== (int)$authId);
                $names = array_map(static fn ($participant) => $participant['display_name'], $otherParticipants);
                $participantSummary = empty($names)
                    ? __t('chats.index.just_you', 'Just you')
                    : implode(', ', $names);
                $participantCount = count($participantList);
                $memberLabel = $participantCount === 1
                    ? __t('chats.index.members_single', '1 member')
                    : __t('chats.index.members_plural', ':count members', ['count' => number_format($participantCount)]);
                $lastTimestamp = $chat['last_created_at'] ?? $chat['updated_at'] ?? null;
                $avatarPreview = array_slice($participantCount > 1 ? $otherParticipants : $participantList, 0, 4);
                $spaceSlug = $chat['space_slug'] ?? null;
                $spaceName = $chat['space_name'] ?? null;
                $isSpaceChat = !empty($spaceSlug);
                $badgeLabel = $isSpaceChat ? ($spaceName ?: $spaceSlug) : null;
                ?>
                <li class="chat-list-item" data-chat-key="<?= e($chatPublicId) ?>">
                    <a class="chat-card" href="/chats/<?php echo e($chatPublicId); ?>">
                        <?php if ($avatarPreview): ?>
                            <div class="chat-list-avatars">
                                <?php foreach ($avatarPreview as $participant): ?>
                                    <?php
                                    $avatarName = (string)($participant['display_name'] ?? $participant['username']);
                                    $avatarImage = $participant['profile_image_path'] ?? null;
                                    $avatarSize = 'xsmall';
                                    $avatarClass = 'chat-list-avatar';
                                    ?>
                                    <?php include base_path('src/Views/components/avatar.php'); ?>
                                    <?php unset($avatarName, $avatarImage, $avatarSize, $avatarClass, $avatarAlt); ?>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <?= Ui::silk('comment') ?>
                        <?php endif; ?>
                        <div class="chat-card-body">
                            <div class="chat-card-title-row">
                                <div>
                                    <h2><?php echo e($chat['title']); ?></h2>
                                    <?php if ($badgeLabel): ?>
                                        <div class="chat-space-label">
                                            <?php echo e(__t('chats.index.space_badge', 'Space chat:')); ?>
                                            <span><?php echo e($badgeLabel); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($lastTimestamp): ?>
                                    <?= Ui::relativeTime($lastTimestamp) ?>
                                <?php endif; ?>
                            </div>
                            <div class="chat-card-meta">
                                <p class="chat-list-participants">
                                    <?php echo e($participantSummary); ?>
                                    <?php if ($participantCount > 1): ?>
                                        <span class="chat-list-count">• <?php echo e($memberLabel); ?></span>
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>
                        <?= Ui::icon('arrow-right') ?>
                    </a>
                    <div class="chat-list-preview" id="latest-<?= $chatId ?>" data-message-id="<?= (int)($chat['last_id'] ?? 0) ?>">
                        <?php if (isset($chat['last_id'])): ?>
                            <?= $this->component('chat_content', [
                                'chatKey' => $chatPublicId,
                                'messageId' => (int)$chat['last_id'],
                                'body' => (string)$chat['last_body'],
                                'inList' => true,
                            ]) ?>
                        <?php else: ?>
                            <p class="chat-list-empty"><?= e(__t('chats.index.no_messages_preview', 'No messages yet.')) ?></p>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
