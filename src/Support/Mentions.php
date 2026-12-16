<?php

namespace RedeLivre\Support;

use DOMDocument;
use DOMNode;
use DOMText;
use RedeLivre\Core\Application;

final class Mentions
{
    // Match punctuation outside a handle, skipping email addresses and URL paths.
    private const PATTERN = '~(?<![\p{L}\p{N}_@/+.-])@([a-z0-9_][a-z0-9_.]{0,48}[a-z0-9_]|[a-z0-9_])(?:@([a-z0-9](?:[a-z0-9.-]{0,188}[a-z0-9])?))?(?![a-z0-9_@]|\.[a-z0-9_])~iu';
    private const MAX_MENTIONS = 20;
    private const LINK_CLASS = 'mention-link';
    private const SKIPPED_TAGS = ['a', 'code', 'pre', 'style', 'script'];
    private static ?string $cachedLocalDomain = null;

    /**
     * @return string[]
     */
    public static function extract(string $text): array
    {
        if ($text === '') {
            return [];
        }

        if (!preg_match_all(self::PATTERN, $text, $matches)) {
            return [];
        }

        $usernames = [];
        $localDomain = self::localDomain();
        foreach ($matches[1] as $index => $rawUsername) {
            $normalized = strtolower((string)$rawUsername);
            if ($normalized === '') {
                continue;
            }
            $rawDomain = $matches[2][$index] ?? '';
            $domain = $rawDomain !== '' ? strtolower((string)$rawDomain) : '';
            if ($domain !== '' && $domain !== $localDomain) {
                continue;
            }
            $usernames[$normalized] = true;
            if (count($usernames) >= self::MAX_MENTIONS) {
                break;
            }
        }

        return array_keys($usernames);
    }

    /** Only notify about links a reader sees. Code and Markdown links are skipped. */
    public static function fromPost(string $title, string $body): array
    {
        $names = self::extract($title);
        if (str_contains($body, '@') && preg_match_all('/data-mention="([^"]+)"/', Markdown::render($body), $handles)) {
            foreach ($handles[1] as $handle) {
                if (!str_contains($handle, '@')) {
                    $names[] = $handle;
                }
            }
        }
        return array_slice(array_values(array_unique($names)), 0, self::MAX_MENTIONS);
    }

    public static function linkifyHtml(string $html, string $linkClass = self::LINK_CLASS): string
    {
        if ($html === '' || !preg_match(self::PATTERN, $html)) {
            return $html;
        }

        if (!class_exists(DOMDocument::class)) {
            return $html;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $wrapped = '<div>' . $html . '</div>';
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            return $html;
        }

        $container = $document->getElementsByTagName('div')->item(0);
        if ($container === null) {
            return $html;
        }

        self::traverseMentionNodes($container, $linkClass);

        $output = '';
        foreach ($container->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }
        return $output;
    }

    private static function traverseMentionNodes(DOMNode $node, string $linkClass): void
    {
        if (!$node->hasChildNodes()) {
            return;
        }

        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMText) {
                self::replaceMentionText($child, $linkClass);
                continue;
            }
            if ($child->nodeType === XML_ELEMENT_NODE && self::shouldProcessTag($child->nodeName)) {
                self::traverseMentionNodes($child, $linkClass);
            }
        }
    }

    private static function replaceMentionText(DOMText $textNode, string $linkClass): void
    {
        $text = $textNode->wholeText;
        if ($text === '' || !preg_match_all(self::PATTERN, $text, $matches, PREG_OFFSET_CAPTURE)) {
            return;
        }

        $owner = $textNode->ownerDocument;
        if (!$owner) {
            return;
        }

        $fragment = $owner->createDocumentFragment();
        $cursor = 0;
        $localDomain = self::localDomain();
        foreach ($matches[0] as $index => $matchData) {
            [$matchText, $offset] = $matchData;
            $segment = substr($text, $cursor, $offset - $cursor);
            if ($segment !== '') {
                $fragment->appendChild($owner->createTextNode($segment));
            }
            $username = strtolower($matches[1][$index][0]);
            $domain = '';
            if (isset($matches[2][$index][0])) {
                $domain = strtolower((string)$matches[2][$index][0]);
            }

            if ($domain !== '' && $localDomain !== null && $domain === $localDomain) {
                $domain = '';
            }

            $anchor = $owner->createElement('a');
            $href = $domain === ''
                ? '/users/' . rawurlencode($username)
                : self::remoteProfileUrl($username, $domain);
            $anchor->setAttribute('href', $href);
            if ($linkClass !== '') {
                $anchor->setAttribute('class', $linkClass);
            }
            $handle = $domain === '' ? $username : ($username . '@' . $domain);
            $anchor->setAttribute('data-mention', $handle);
            $anchor->appendChild($owner->createTextNode($matchText));
            $fragment->appendChild($anchor);
            $cursor = $offset + strlen($matchText);
        }

        $tail = substr($text, $cursor);
        if ($tail !== '') {
            $fragment->appendChild($owner->createTextNode($tail));
        }

        $parent = $textNode->parentNode;
        if ($parent !== null) {
            $parent->replaceChild($fragment, $textNode);
        }
    }

    private static function shouldProcessTag(string $tagName): bool
    {
        return !in_array(strtolower($tagName), self::SKIPPED_TAGS, true);
    }

    private static function remoteProfileUrl(string $username, string $domain): string
    {
        $cleanDomain = strtolower(preg_replace('/[^a-z0-9.:-]+/i', '', $domain) ?? $domain);
        if ($cleanDomain === '') {
            return '#';
        }
        return 'https://' . $cleanDomain . '/@' . rawurlencode($username);
    }

    private static function localDomain(): ?string
    {
        if (self::$cachedLocalDomain !== null) {
            return self::$cachedLocalDomain === '' ? null : self::$cachedLocalDomain;
        }

        try {
            $app = Application::getInstance();
            $base = (string)($app->config('federation.public_url', '') ?: $app->config('app.base_url', ''));
        } catch (\Throwable) {
            self::$cachedLocalDomain = '';
            return null;
        }

        $host = null;
        if ($base !== '') {
            $host = parse_url($base, PHP_URL_HOST);
            if ($host === null && !str_contains($base, '://')) {
                $host = $base;
            }
        }

        if (is_string($host) && $host !== '') {
            $host = strtolower($host);
            self::$cachedLocalDomain = $host;
            return $host;
        }

        self::$cachedLocalDomain = '';
        return null;
    }
}
