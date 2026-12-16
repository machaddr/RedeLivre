<?php

namespace RedeLivre\Support;

use DOMDocument;

final class Rss
{
    /**
     * @param array{title:string,link:string,description:string,language?:string,lastBuildDate?:string} $channel
     * @param array<int,array{title:string,link:string,description:string,guid:string,pubDate:?string}> $items
     */
    public static function render(array $channel, array $items): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = false;

        $rss = $dom->createElement('rss');
        $rss->setAttribute('version', '2.0');
        $dom->appendChild($rss);

        $channelNode = $dom->createElement('channel');
        $rss->appendChild($channelNode);

        self::appendChild($dom, $channelNode, 'title', $channel['title'] ?? '');
        self::appendChild($dom, $channelNode, 'link', $channel['link'] ?? '');
        self::appendChild($dom, $channelNode, 'description', $channel['description'] ?? '');
        if (!empty($channel['language'])) {
            self::appendChild($dom, $channelNode, 'language', $channel['language']);
        }
        if (!empty($channel['lastBuildDate'])) {
            self::appendChild($dom, $channelNode, 'lastBuildDate', $channel['lastBuildDate']);
        }

        foreach ($items as $item) {
            $itemNode = $dom->createElement('item');
            $channelNode->appendChild($itemNode);

            self::appendChild($dom, $itemNode, 'title', $item['title'] ?? '');
            self::appendChild($dom, $itemNode, 'link', $item['link'] ?? '');
            $description = $item['description'] ?? '';
            $descriptionNode = $dom->createElement('description');
            $descriptionNode->appendChild($dom->createCDATASection($description));
            $itemNode->appendChild($descriptionNode);

            self::appendChild($dom, $itemNode, 'guid', $item['guid'] ?? '');
            if (!empty($item['pubDate'])) {
                self::appendChild($dom, $itemNode, 'pubDate', $item['pubDate']);
            }
        }

        return (string)$dom->saveXML();
    }

    private static function appendChild(DOMDocument $dom, \DOMElement $parent, string $name, string $value): void
    {
        $parent->appendChild($dom->createElement($name, $value));
    }
}
