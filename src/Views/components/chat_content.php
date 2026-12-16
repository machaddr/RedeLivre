<?php
use RedeLivre\Documents\ConversationFile;
use RedeLivre\Support\Markdown;

/** The chat list and transcript render the same message and private file. */
if ($body !== ''):
    $html = !empty($inList) ? Markdown::renderListing($body) : Markdown::render($body);
    // Older composers could leave an isolated delimiter after a fenced block.
    $html = preg_replace('~(</code></pre>)\s*<p>`</p>\s*$~', '$1', $html) ?? $html;
    ?>
    <div class="chat-message-body conversation-text" dir="auto"><?= $html ?></div>
<?php endif; ?>
<?= $this->component('conversation_file', [
    'key' => ConversationFile::messageKey($chatKey, $messageId),
    'url' => '/chats/' . rawurlencode($chatKey) . '/messages/' . $messageId . '/attachment',
]) ?>
