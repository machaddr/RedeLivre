<?php

declare(strict_types=1);

namespace RedeLivre\Support;

use RedeLivre\Documents\ConversationFile;
use RedeLivre\Documents\PostDocument;

/** The index never needs to embed active links, source code or remote media. */
final class ChatPreview
{
    public static function forChat(array $chat): ?string
    {
        if (!isset($chat['last_body'])) return null;

        $parts = [];
        if (isset($chat['last_id'], $chat['public_id'])) {
            $file = PostDocument::metadata(ConversationFile::messageKey((string)$chat['public_id'], (int)$chat['last_id']));
            if ($file) {
                $kind = $file['kind'] ?? 'document';
                $parts[] = __('chats.preview.' . $kind) . ' · ' . mb_strimwidth($file['name'], 0, 52, '…');
            }
        }
        $summary = self::text((string)$chat['last_body']);
        if ($summary !== '') $parts[] = $summary;
        return $parts ? implode(' — ', $parts) : __('files.label');
    }

    public static function text(string $source): string
    {
        if (trim($source) === '') return '';
        // Most messages contain only words and punctuation. Avoid a DOM pass for them.
        if (preg_match('/^[\p{L}\p{M}\p{N} ,.!?@]+$/uD', $source)) {
            return mb_strimwidth(trim(preg_replace('/ +/', ' ', $source)), 0, 120, '…', 'UTF-8');
        }
        $html = Markdown::render($source);
        $dom = new \DOMDocument();
        $dom->loadHTML('<meta charset="utf-8"><body>' . $html . '</body>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//code | //img | //hr | //br') as $node) {
            $label = match ($node->nodeName) {
                'code' => __('editor.code'),
                'img' => __('chats.preview.image'),
                'hr' => '—',
                default => ' ',
            };
            if ($node->nodeName === 'code' && preg_match('/^language-([a-z0-9#+._-]{1,24})$/i', $node->getAttribute('class'), $match)) {
                $language = self::language(strtolower($match[1]));
                if ($language !== null) $label .= ' · ' . $language;
            }
            if ($node->nodeName === 'img' && trim($node->getAttribute('alt')) !== '') {
                $label .= ' · ' . $node->getAttribute('alt');
            }
            $node->parentNode->replaceChild($dom->createTextNode(' ' . $label . ' '), $node);
        }
        foreach ($xpath->query('//li | //p | //td | //th | //pre') as $block) {
            $block->appendChild($dom->createTextNode(' '));
        }
        $text = trim(preg_replace('/\s+/u', ' ', $dom->getElementsByTagName('body')->item(0)?->textContent ?? '') ?? '');
        return mb_strimwidth($text, 0, 120, '…', 'UTF-8');
    }

    /** Use the editor's spelling for known languages. Never echo arbitrary fence metadata. */
    private static function language(string $id): ?string
    {
        static $names = null;
        if ($names === null) {
            $names = [];
            $path = base_path('public/assets/highlight/11.13.0/languages.json');
            $catalogue = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
            foreach ($catalogue ?? [] as $key => $entry) {
                $names[$key] = $entry[0];
                foreach (array_slice($entry, 1) as $alias) {
                    $names[strtolower($alias)] ??= $entry[0];
                }
            }
        }
        return $names[$id] ?? null;
    }
}
