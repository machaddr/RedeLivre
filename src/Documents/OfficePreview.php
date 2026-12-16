<?php

declare(strict_types=1);

namespace RedeLivre\Documents;

use DOMElement;
use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use PhpZip\ZipFile;

/**
 * Read a bounded text/table preview without extracting files to disk.
 * Never resolve linked content, run macros or evaluate spreadsheet formulas.
 */
final class OfficePreview
{
    private const MAX_ENTRIES = 1500;
    private const PART_LIMIT = 4_194_304;
    private const ROWS = 60;
    private const COLUMNS = 20;
    private int $remaining = 8_388_608;
    private int $characters = 100_000;
    private bool $limited = false;
    private ZipFile $zip;
    private OfficePictures $pictures;

    public function read(string $path, string $extension): array
    {
        $this->zip = (new ZipFile())->openFile($path);
        $this->pictures = new OfficePictures($this->zip, $this->xml(...), $this->part(...));
        try {
            $this->checkArchive($extension);
            $pages = match ($extension) {
                'docx' => $this->document($this->xml('word/document.xml'), 'body'),
                'odt' => $this->document($this->xml('content.xml'), 'text'),
                'xlsx' => $this->workbook(),
                'ods' => $this->openSheets(),
                'pptx' => $this->presentation(),
                'odp' => $this->openSlides(),
                default => throw new InvalidArgumentException('Unsupported document'),
            };
            if (!$pages) throw new InvalidArgumentException('No readable pages');
            return ['pages' => $pages, 'images' => $this->pictures->all(),
                'limited' => $this->limited || $this->pictures->limited()];
        } finally {
            $this->zip->close();
        }
    }

    private function checkArchive(string $extension): void
    {
        if (count($this->zip) > self::MAX_ENTRIES) throw new InvalidArgumentException('Too many files');
        $total = 0;
        foreach ($this->zip->getEntries() as $entry) {
            if ($entry->isEncrypted() || $entry->isUnixSymlink() || !in_array($entry->getCompressionMethod(), [0, 8], true) ||
                preg_match('~(?:^|/)(?:\.\.|scripts|basic|activex|embeddings|vbaproject\.bin)(?:/|$)~i', $entry->getName())) {
                throw new InvalidArgumentException('Unsupported archive entry');
            }
            $total += $entry->getUncompressedSize();
            if ($total > 80 * 1024 * 1024) throw new InvalidArgumentException('Archive exceeds size limit');
        }
        if (str_starts_with($extension, 'od')) {
            $format = ['odt' => 'text', 'ods' => 'spreadsheet', 'odp' => 'presentation'][$extension];
            if ($this->part('mimetype', 150) !== 'application/vnd.oasis.opendocument.' . $format) {
                throw new InvalidArgumentException('Wrong document type');
            }
        } else {
            $format = ['docx' => 'wordprocessingml.document', 'xlsx' => 'spreadsheetml.sheet', 'pptx' => 'presentationml.presentation'][$extension];
            $types = $this->xml('[Content_Types].xml');
            $mime = 'application/vnd.openxmlformats-officedocument.' . $format . '.main+xml';
            if (!$types->evaluate('boolean(//*[@ContentType="' . $mime . '"])')) {
                throw new InvalidArgumentException('Wrong document type');
            }
        }
    }

    private function part(string $part, int $limit): string
    {
        $size = $this->zip->getEntry($part)->getUncompressedSize();
        if ($size < 1 || $size > $limit || (!str_contains($part, '/media/') && !str_starts_with($part, 'Pictures/') && ($this->remaining -= $size) < 0)) {
            throw new InvalidArgumentException('Invalid part size');
        }
        $stream = $this->zip->getEntryStream($part);
        try {
            $bytes = stream_get_contents($stream, $size + 1);
            if ($bytes === false || strlen($bytes) !== $size) throw new InvalidArgumentException('Invalid stream');
            return $bytes;
        } finally {
            fclose($stream);
        }
    }

    private function xml(string $part): DOMXPath
    {
        $xml = $this->part($part, self::PART_LIMIT);
        if (!is_string($xml) || str_contains($xml, "\0") || stripos($xml, '<!DOCTYPE') !== false ||
            substr_count($xml, '<') > 100_000 || !mb_check_encoding($xml, 'UTF-8')) {
            throw new InvalidArgumentException('Invalid XML');
        }
        $document = new DOMDocument();
        if (!$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT) || $document->doctype) {
            throw new InvalidArgumentException('Could not read XML');
        }
        return new DOMXPath($document);
    }

    private function text(string $value, int $max = 2000): string
    {
        $value = trim($value);
        $length = min($this->characters, $max);
        $result = mb_substr($value, 0, $length);
        $this->characters -= mb_strlen($result);
        if ($value !== $result) $this->limited = true;
        return $result;
    }

    /** Keep pictures with the paragraph or table that contains their anchor. */
    private function document(DOMXPath $xml, string $root): array
    {
        $blocks = [];
        $part = $root === 'body' ? 'word/document.xml' : 'content.xml';
        foreach ($xml->query('//*[local-name()="' . $root . '"]/*') as $node) {
            if (count($blocks) >= 300 || !$this->characters) {
                $this->limited = true;
                break;
            }
            if (in_array($node->localName, ['tbl', 'table'], true)) {
                $blocks[] = ['table' => $this->rows($xml, $node, [], $part)];
                continue;
            }
            array_push($blocks, ...$this->pictures->blocks($xml, $part, $node));
            if (!in_array($node->localName, ['p', 'h'], true)) continue;
            $value = $this->text($node->textContent);
            if ($value === '') continue;
            $style = $xml->evaluate('string(.//*[local-name()="pStyle"]/@*[local-name()="val"])', $node);
            $blocks[] = ['text' => $value, 'heading' => $node->localName === 'h' || preg_match('/^(title|heading)/i', $style) === 1];
        }
        return array_chunk($blocks ?: [['text' => '']], 18);
    }

    private function rows(DOMXPath $xml, DOMElement $parent, array $shared = [], string $part = 'content.xml'): array
    {
        $rows = [];
        foreach ($xml->query('./*[local-name()="row" or local-name()="table-row" or local-name()="tr"]', $parent) as $row) {
            if (count($rows) >= self::ROWS || !$this->characters) {
                $this->limited = true;
                break;
            }
            $values = [];
            foreach ($xml->query('./*[local-name()="c" or local-name()="table-cell" or local-name()="tc"]', $row) as $cell) {
                if (count($values) >= self::COLUMNS) {
                    $this->limited = true;
                    break;
                }
                $value = $cell->textContent;
                if ($cell->localName === 'c') {
                    if (preg_match('/^([A-Z]+)\d+$/', $cell->getAttribute('r'), $match)) {
                        $col = strlen($match[1]) === 1 ? ord($match[1]) - 65 : self::COLUMNS;
                        if ($col >= self::COLUMNS) { $this->limited = true; break; }
                        while (count($values) < $col) $values[] = '';
                    }
                    $value = $xml->evaluate('string(./*[local-name()="v" or local-name()="is"])', $cell);
                    if ($cell->getAttribute('t') === 's') $value = $shared[(int)$value] ?? '';
                }
                $pictures = $this->pictures->blocks($xml, $part, $cell);
                $value = $this->text($value, 350);
                $values[] = $pictures ? ['text' => $value, 'images' => $pictures] : $value;
                if ($cell->localName === 'table-cell') {
                    $repeat = (int)$xml->evaluate('string(@*[local-name()="number-columns-repeated"])', $cell);
                    while ($repeat-- > 1 && count($values) < self::COLUMNS) $values[] = end($values);
                }
            }
            if (array_filter($values, static fn ($value) => $value !== '')) $rows[] = $values;
        }
        return $rows;
    }

    private function workbook(): array
    {
        $shared = [];
        if ($this->zip->hasEntry('xl/sharedStrings.xml')) {
            $strings = $this->xml('xl/sharedStrings.xml');
            foreach ($strings->query('//*[local-name()="si"]') as $entry) {
                $shared[] = mb_substr($entry->textContent, 0, 350);
            }
            unset($strings);
        }
        $book = $this->xml('xl/workbook.xml');
        $relationships = $this->xml('xl/_rels/workbook.xml.rels');
        $parts = [];
        foreach ($relationships->query('//*[local-name()="Relationship"]') as $rel) {
            if (preg_match('~^(?:/xl/)?(worksheets/sheet[0-9]+\.xml)$~', $rel->getAttribute('Target'), $match)) {
                $parts[$rel->getAttribute('Id')] = 'xl/' . $match[1];
            }
        }
        $pages = [];
        foreach ($book->query('//*[local-name()="sheet"]') as $sheet) {
            if (count($pages) >= 12 || !$this->characters) { $this->limited = true; break; }
            if (in_array($sheet->getAttribute('state'), ['hidden', 'veryHidden'], true)) continue;
            $key = $book->evaluate('string(@*[local-name()="id"])', $sheet);
            if (!isset($parts[$key])) continue;
            $xml = $this->xml($parts[$key]);
            $data = $xml->query('//*[local-name()="sheetData"]')->item(0);
            if (!$data) continue;
            $part = $parts[$key];
            $blocks = [['heading' => true, 'text' => $this->text($sheet->getAttribute('name'))],
                ['table' => $this->rows($xml, $data, $shared, $part)]];
            foreach ($this->pictures->targets($part) as $drawing) {
                if (!preg_match('~^xl/drawings/drawing[0-9]+\.xml$~', $drawing)) continue;
                array_push($blocks, ...$this->pictures->blocks($this->xml($drawing), $drawing));
            }
            $pages[] = $blocks;
        }
        return $pages;
    }

    private function openSheets(): array
    {
        $xml = $this->xml('content.xml');
        $pages = [];
        foreach ($xml->query('//*[local-name()="spreadsheet"]/*[local-name()="table"]') as $sheet) {
            if (count($pages) >= 12 || !$this->characters) { $this->limited = true; break; }
            $name = $xml->evaluate('string(@*[local-name()="name"])', $sheet);
            $blocks = [['heading' => true, 'text' => $this->text($name)], ['table' => $this->rows($xml, $sheet)]];
            foreach ($xml->query('./*[local-name()="shapes"]', $sheet) as $shape) {
                array_push($blocks, ...$this->pictures->blocks($xml, 'content.xml', $shape));
            }
            $pages[] = $blocks;
        }
        return $pages;
    }

    private function slide(DOMXPath $xml, ?DOMElement $node = null): array
    {
        $blocks = [];
        foreach ($xml->query('.//*[local-name()="p" and not(ancestor::*[local-name()="notes"])]', $node) as $paragraph) {
            if (count($blocks) >= 50 || !$this->characters) { $this->limited = true; break; }
            $value = $this->text($paragraph->textContent);
            if ($value !== '') $blocks[] = ['text' => $value, 'heading' => !$blocks];
        }
        return $blocks;
    }

    private function presentation(): array
    {
        $pages = [];
        $parts = [];
        foreach ($this->zip->getListFiles() as $name) {
            if (preg_match('~^ppt/slides/slide[0-9]+\.xml$~', $name)) $parts[] = $name;
        }
        natsort($parts);
        foreach ($parts as $name) {
            if (count($pages) >= 40 || !$this->characters) { $this->limited = true; break; }
            $xml = $this->xml($name);
            $pages[] = [...$this->slide($xml), ...$this->pictures->blocks($xml, $name)];
        }
        return $pages;
    }

    private function openSlides(): array
    {
        $xml = $this->xml('content.xml');
        $pages = [];
        foreach ($xml->query('//*[local-name()="presentation"]/*[local-name()="page"]') as $slide) {
            if (count($pages) >= 40 || !$this->characters) { $this->limited = true; break; }
            $pages[] = [...$this->slide($xml, $slide), ...$this->pictures->blocks($xml, 'content.xml', $slide)];
        }
        return $pages;
    }
}
