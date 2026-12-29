<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use DateTimeImmutable;
use DOMDocument;
use Generator;
use SimpleXMLElement;
use XMLReader;

/** @internal */
final class XmlFile
{
    /**
     * Fails if the file is cut or damaged, even after some elements: a cut list must not look like a short one.
     *
     * @return Generator<int, SimpleXMLElement>
     * @throws UnreadableListException
     */
    public static function elements(string $path, string ...$names): Generator
    {
        $xml = self::open($path);

        try {
            $complete = false;
            $more = @$xml->read();
            while ($more) {
                if (XMLReader::ELEMENT === $xml->nodeType && in_array($xml->localName, $names, true)) {
                    $node = @$xml->expand(new DOMDocument());
                    $element = false === $node ? null : simplexml_import_dom($node);
                    if (null === $element) {
                        break;
                    }
                    yield $element;
                    $more = @$xml->next();
                    continue;
                }
                $complete = $complete || (XMLReader::END_ELEMENT === $xml->nodeType && 0 === $xml->depth);
                $more = @$xml->read();
            }
        } finally {
            $xml->close();
        }

        if (! $complete) {
            throw new UnreadableListException("The file $path is not a complete XML");
        }
    }

    /**
     * An attribute of the root element, without reading the rest of the file.
     *
     * @throws UnreadableListException
     */
    public static function rootAttribute(string $path, string $root, string $attribute): ?string
    {
        $xml = self::open($path);

        try {
            while (@$xml->read()) {
                if (XMLReader::ELEMENT === $xml->nodeType) {
                    return $root === $xml->localName ? $xml->getAttribute($attribute) : null;
                }
            }
        } finally {
            $xml->close();
        }

        throw new UnreadableListException("The file $path is not an XML");
    }

    /** @throws UnreadableListException */
    private static function open(string $path): XMLReader
    {
        $xml = new XMLReader();
        if (! is_file($path) || ! @$xml->open($path, null, LIBXML_NONET)) {
            throw new UnreadableListException("The file $path cannot be opened");
        }

        return $xml;
    }

    /** @return list<string> the different texts found, without the empty ones */
    public static function values(SimpleXMLElement $element, string $xpath): array
    {
        $values = [];
        foreach ($element->xpath($xpath) ?: [] as $node) {
            $value = self::text($node);
            if ('' !== $value && ! in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /** Without the date if it does not exist, such as February 31st */
    public static function date(string $format, SimpleXMLElement|string|null $text): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat("!$format", self::text($text));

        return false === $date || false !== DateTimeImmutable::getLastErrors() ? null : $date;
    }

    public static function text(SimpleXMLElement|string|null ...$parts): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', implode(' ', $parts)));
    }
}
