<?php

namespace RedeLivre\Support;

final class Markdown
{
    private static ?Parsedown $parser = null;

    private static function parser(): Parsedown
    {
        if (self::$parser === null) {
            $parser = new Parsedown();
            $parser->setSafeMode(true);
            $parser->setBreaksEnabled(true);
            self::$parser = $parser;
        }
        return self::$parser;
    }

    public static function render(string $source): string
    {
        if ($source === '') {
            return '';
        }
        $html = self::parser()->text($source);
        return Mentions::linkifyHtml($html);
    }

    /** Keep complete Markdown blocks intact while deferring images below the fold. */
    public static function renderListing(string $source): string
    {
        return str_replace('<img ', '<img loading="lazy" decoding="async" referrerpolicy="no-referrer" ', self::render($source));
    }

    public static function plain(string $source): string
    {
        if ($source === '') {
            return '';
        }
        $html = self::render($source);
        $text = strip_tags($html);
        return html_entity_decode($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function excerpt(string $source, int $length = 200, string $suffix = '…'): string
    {
        $plain = trim(self::plain($source));
        if ($plain === '') {
            return '';
        }
        return mb_strimwidth($plain, 0, $length, $suffix, 'UTF-8');
    }

    /** A single paragraph for indexes, with no dangling links or split words. */
    public static function summary(string $source, int $length = 230): string
    {
        $plain = trim(preg_replace('/\s+/u', ' ', self::plain($source)) ?? '');
        if (mb_strwidth($plain, 'UTF-8') <= $length) {
            return $plain;
        }
        $start = mb_strimwidth($plain, 0, $length - 1, '', 'UTF-8');
        $word = mb_strrpos($start, ' ');
        if ($word !== false && $word > mb_strlen($start) * .75) {
            $start = mb_substr($start, 0, $word);
        }
        return rtrim($start, " ,.;:") . '…';
    }

    public static function renderPreview(string $source, int $length = 220, string $suffix = '…'): string
    {
        $source = trim($source);
        if ($source === '') {
            return '';
        }

        $blocks = preg_split('/(\r\n|\r|\n){2,}/', $source);
        if ($blocks === false) {
            $blocks = [$source];
        }

        $accumulated = [];
        $consumed = 0;
        $truncated = false;

        foreach ($blocks as $block) {
            $block = trim((string)$block);
            if ($block === '') {
                continue;
            }

            $blockLength = mb_strlen($block, 'UTF-8');

            if ($consumed + $blockLength <= $length) {
                $accumulated[] = $block;
                $consumed += $blockLength;
                continue;
            }

            $remaining = max(0, $length - $consumed);
            if ($remaining > 0) {
                $slice = mb_strimwidth($block, 0, $remaining, '', 'UTF-8');
                $accumulated[] = rtrim($slice);
            }
            $truncated = true;
            break;
        }

        if (!$truncated) {
            $nonEmptyBlocks = array_filter(
                array_map(static fn ($value) => trim((string)$value), $blocks),
                static fn ($value) => $value !== ''
            );
            if (count($accumulated) < count($nonEmptyBlocks)) {
                $truncated = true;
            }
        }

        if (empty($accumulated)) {
            return '';
        }

        $previewSource = trim(implode("\n\n", $accumulated));
        if ($previewSource === '') {
            return '';
        }

        $rendered = self::render($previewSource);

        if ($truncated) {
            $rendered = rtrim($rendered) . '<span class="markdown-preview-ellipsis">' .
                htmlspecialchars($suffix, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
        }

        return $rendered;
    }
}
