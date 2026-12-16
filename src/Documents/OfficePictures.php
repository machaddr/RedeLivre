<?php

declare(strict_types=1);

namespace RedeLivre\Documents;

use Closure;
use DOMElement;
use DOMXPath;
use PhpZip\ZipFile;

/** Resolve only pictures stored in this archive. Never follow external links or open filesystem paths. */
final class OfficePictures
{
    private array $relationships = [];
    private array $index = [];
    private array $images = [];
    private int $remaining = 12_582_912;
    private bool $limited = false;

    public function __construct(
        private ZipFile $archive,
        private Closure $loadXml,
        private Closure $readPart,
    ) {}

    public function all(): array { return $this->images; }
    public function limited(): bool { return $this->limited; }

    /** Relationship IDs are local to the part containing a drawing. */
    public function targets(string $part): array
    {
        if (isset($this->relationships[$part])) return $this->relationships[$part];
        $directory = dirname($part);
        $rels = $directory . '/_rels/' . basename($part) . '.rels';
        $links = [];
        if ($this->archive->hasEntry($rels)) {
            $xml = ($this->loadXml)($rels);
            foreach ($xml->query('//*[local-name()="Relationship"]') as $rel) {
                if (strcasecmp($rel->getAttribute('TargetMode'), 'External') === 0) continue;
                $target = rawurldecode($rel->getAttribute('Target'));
                if (strpbrk($target, "\\:\0") !== false || str_starts_with($target, '//')) continue;
                $segments = str_starts_with($target, '/') ? [] : explode('/', $directory);
                foreach (explode('/', $target) as $segment) {
                    if ($segment === '..') array_pop($segments);
                    elseif ($segment !== '.' && $segment !== '') $segments[] = $segment;
                }
                $links[$rel->getAttribute('Id')] = implode('/', $segments);
            }
        }
        return $this->relationships[$part] = $links;
    }

    private function register(string $name): ?int
    {
        if (isset($this->index[$name])) return $this->index[$name];
        if (!preg_match('~^(?:(?:word|xl|ppt)/media|Pictures)/[^/]+$~i', $name) ||
            !$this->archive->hasEntry($name) || count($this->images) >= 100) {
            $this->limited = true;
            return null;
        }
        try {
            $size = $this->archive->getEntry($name)->getUncompressedSize();
            if ($size > $this->remaining) {
                $this->limited = true;
                return null;
            }
            $this->remaining -= $size;
            $bytes = ($this->readPart)($name, $size);
            $info = @getimagesizefromstring($bytes);
            if (!$info || $info[0] * $info[1] > 45_000_000 ||
                !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'], true)) {
                $this->limited = true;
                return null;
            }
            $id = count($this->images);
            $this->images[] = 'data:' . $info['mime'] . ';base64,' . base64_encode($bytes);
            return $this->index[$name] = $id;
        } catch (\Throwable) {
            $this->limited = true;
            return null;
        }
    }

    private function pixels(string $measure): int
    {
        if (!preg_match('/^([0-9.]+)(cm|mm|in|pt|px)?$/', $measure, $match)) return 0;
        $multiplier = match ($match[2] ?? '') {
            'cm' => 96 / 2.54, 'mm' => 96 / 25.4, 'in' => 96, 'pt' => 96 / 72, 'px' => 1,
            default => 1 / 9525, // DrawingML EMUs to CSS pixels.
        };
        return (int)min(4000, round((float)$match[1] * $multiplier));
    }

    public function blocks(DOMXPath $xml, string $part, ?DOMElement $node = null): array
    {
        $blocks = [];
        $targets = $part === 'content.xml' ? [] : $this->targets($part);
        foreach ($xml->query('.//*[local-name()="blip" or local-name()="imagedata" or local-name()="image"]', $node) as $picture) {
            $open = $picture->localName === 'image';
            if ($open) {
                $name = rawurldecode($xml->evaluate('string(@*[local-name()="href"])', $picture));
                if (str_starts_with($name, './')) $name = substr($name, 2);
            } else {
                $key = $xml->evaluate('string(@*[local-name()="embed" or local-name()="id"])', $picture);
                $name = $targets[$key] ?? '';
            }
            $id = $this->register($name);
            if ($id === null) continue;
            $holder = $xml->query('ancestor::*[local-name()="inline" or local-name()="anchor" or local-name()="frame" or local-name()="pic"][1]', $picture)->item(0);
            $width = $description = '';
            if ($holder) {
                $width = $xml->evaluate($open ? 'string(@*[local-name()="width"])' :
                    'string(.//*[local-name()="ext" or local-name()="extent"]/@cx)', $holder);
                $description = $xml->evaluate('string(.//@descr | .//*[local-name()="desc"])', $holder);
            }
            $blocks[] = ['image' => $id, 'width' => $this->pixels($width), 'alt' => mb_substr($description, 0, 250)];
        }
        return $blocks;
    }
}
