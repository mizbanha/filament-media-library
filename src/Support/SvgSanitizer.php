<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Strips what makes an SVG dangerous to serve from the site's own domain:
 * scripts, event handlers, javascript:/data: links, <foreignObject> (HTML
 * inside the image), external entities and remote references.
 */
final class SvgSanitizer
{
    private const FORBIDDEN = ['script', 'foreignobject', 'iframe', 'embed', 'object', 'handler', 'listener'];

    /** The cleaned SVG, or null when it is not a parsable SVG at all. */
    public static function clean(string $svg): ?string
    {
        // No DTD, no entities: refuses billion-laughs and XXE outright.
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $svg) === 1) {
            $svg = (string) preg_replace('/<!DOCTYPE[^>\[]*(\[[^\]]*\])?[^>]*>/is', '', $svg);
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || $dom->documentElement === null || strtolower($dom->documentElement->localName) !== 'svg') {
            return null;
        }

        $xpath = new DOMXPath($dom);

        foreach (iterator_to_array($xpath->query('//*') ?: []) as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            // <animate>/<set attributeName="href" to="javascript:…"> turns a harmless link into a script one.
            $animates = in_array(strtolower($node->localName), ['animate', 'set', 'animatemotion', 'animatetransform'], true)
                && in_array(strtolower(trim($node->getAttribute('attributeName'))), ['href', 'xlink:href'], true);

            if ($animates || in_array(strtolower($node->localName), self::FORBIDDEN, true)) {
                $node->parentNode?->removeChild($node);

                continue;
            }

            foreach (iterator_to_array($node->attributes ?? []) as $attribute) {
                $name = strtolower($attribute->nodeName);
                $value = strtolower(preg_replace('/\s+/', '', $attribute->nodeValue ?? '') ?? '');

                $unsafe = str_starts_with($name, 'on')
                    || (in_array($name, ['href', 'xlink:href', 'src', 'action', 'formaction'], true)
                        && (str_starts_with($value, 'javascript:') || str_starts_with($value, 'data:text') || preg_match('#^(https?:)?//#', $value) === 1))
                    || (in_array($name, ['to', 'from', 'values', 'by'], true) && str_contains($value, 'javascript:'))
                    || ($name === 'style' && (str_contains($value, 'javascript:') || str_contains($value, 'expression(') || str_contains($value, 'url(http')));

                if ($unsafe) {
                    $node->removeAttribute($attribute->nodeName);
                }
            }
        }

        return (string) $dom->saveXML($dom->documentElement);
    }
}
