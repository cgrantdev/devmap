<?php

namespace App\Support\VendorPage;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Strict allow-list cleaner for the Brand SEO copy on vendor pages
 * (/brand/{slug}): the intro (with its highlight chips) and the page copy.
 * Advantage Collective spec, Dec 7 2026, rule 10. Runs when Brand SEO is
 * saved and again when the page renders, so copy saved before this
 * cleaner existed is held to the same rules.
 *
 * Kept: p, h2, h3, ul, ol, li, strong, em, a, table, thead, tbody, tr, th,
 * td, span, div, details, summary. Attributes: href on links (http, https,
 * a site path or a #anchor) and class, holding only "chips" or
 * "chip-warn". Everything else goes: scripts, event handlers, iframes,
 * styles, images and other attributes and link types.
 *
 * A heading the page cannot hold becomes the nearest allowed one (h1 to
 * h2, h4-h6 to h3), b and i become strong and em, and any other tag is
 * dropped with its text kept. Coupon SEO and the other editors keep using
 * App\Support\SafeHtml, which this class does not change.
 */
final class VendorPageHtml
{
    private const TAGS = [
        'p', 'h2', 'h3', 'ul', 'ol', 'li', 'strong', 'em', 'a',
        'table', 'thead', 'tbody', 'tr', 'th', 'td', 'span', 'div', 'details', 'summary',
    ];

    /** Renamed to an allowed tag, text and children kept. */
    private const RENAME = [
        'h1' => 'h2',
        'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3',
        'b' => 'strong', 'i' => 'em',
    ];

    /** Removed together with everything inside them. */
    private const DROP = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
        'form', 'input', 'button', 'select', 'option', 'textarea', 'label',
        'noscript', 'template', 'svg', 'math', 'canvas', 'audio', 'video', 'source',
        'link', 'meta', 'base', 'head', 'title', 'img', 'picture',
    ];

    public const CLASSES = ['chips', 'chip-warn'];

    public static function clean(?string $html): ?string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return null;
        }

        // Non-ASCII goes in as numeric entities so no parser default can
        // misread UTF-8; the meta tag makes the output UTF-8 again.
        $ascii = mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'
            .$ascii
            .'</body></html>',
            LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $doc->getElementsByTagName('body')->item(0);
        if (! $body) {
            return null;
        }

        self::cleanChildren($body);

        $out = '';
        foreach (iterator_to_array($body->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }
        $out = trim($out);

        // An emptied visual editor leaves "<p></p>" behind.
        if (trim(html_entity_decode(strip_tags($out), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
            return null;
        }

        return $out;
    }

    /** Stands in for a "<" that does not open a tag while the tags go. */
    private const LT = "\u{E000}";

    /**
     * Plain text for FAQ questions and answers, which the page prints as
     * text: tags removed, surrounding space trimmed, null when empty.
     */
    public static function text(mixed $value): ?string
    {
        // Entities are decoded before the tags go, so an encoded tag
        // ("&lt;script&gt;") cannot come back as a real one, in the page or
        // in the FAQPage JSON-LD.
        $text = html_entity_decode((string) ($value ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // A "<" that cannot open a tag ("ships in <24 hours") is text;
        // strip_tags would drop everything after it. The stand-in is
        // removed from the input first (after decoding, so "&#xE000;" is
        // gone too) and so only ever comes back as such a "<".
        $text = str_replace(self::LT, '', $text);
        $text = preg_replace('/<(?![a-zA-Z\/!?])/u', self::LT, $text) ?? '';
        $text = strip_tags($text);
        // A removed tag can leave the stand-in next to "/" or a letter
        // ("<<b>/script>"): those come back as "< " so they never form a tag.
        $text = preg_replace('/'.self::LT.'(?=[a-zA-Z\/!?])/u', '< ', $text) ?? '';
        $text = trim(str_replace(self::LT, '<', $text));

        return $text === '' ? null : $text;
    }

    /**
     * Agency FAQ pairs as plain text. Pairs left without a question or an
     * answer are dropped.
     *
     * @return list<array{question: string, answer: string}>
     */
    public static function faqs(array $pairs): array
    {
        $out = [];
        foreach ($pairs as $pair) {
            if (! is_array($pair)) {
                continue;
            }
            $question = self::text($pair['question'] ?? null);
            $answer = self::text($pair['answer'] ?? null);
            if ($question !== null && $answer !== null) {
                $out[] = ['question' => $question, 'answer' => $answer];
            }
        }

        return $out;
    }

    private static function cleanChildren(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                continue;
            }
            if (! $child instanceof DOMElement) {
                // Comments, processing instructions, CDATA.
                $node->removeChild($child);

                continue;
            }

            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);

                continue;
            }
            if (isset(self::RENAME[$tag])) {
                $child = self::rename($child, self::RENAME[$tag]);
                $tag = strtolower($child->tagName);
            }
            if (! in_array($tag, self::TAGS, true)) {
                // Unknown wrapper (font, section, br, img...): its text stays.
                self::cleanChildren($child);
                self::unwrap($child);

                continue;
            }

            self::cleanAttributes($child, $tag);
            self::cleanChildren($child);
        }
    }

    private static function cleanAttributes(DOMElement $el, string $tag): void
    {
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->name);
            $value = trim($attr->value);

            if ($name === 'href' && $tag === 'a' && self::safeHref($value)) {
                $el->setAttribute('href', $value);

                continue;
            }
            if ($name === 'class') {
                $classes = array_values(array_intersect(preg_split('/\s+/', $value) ?: [], self::CLASSES));
                if ($classes !== []) {
                    $el->setAttribute('class', implode(' ', array_unique($classes)));

                    continue;
                }
            }
            $el->removeAttribute($attr->name);
        }
    }

    /**
     * http(s) URLs, site paths ("/compare/bpc-157") and #anchors. Not
     * "//host" (another site), not mailto:, tel:, javascript: or data:.
     * Whitespace and control characters are removed before the check,
     * since browsers ignore them inside "javascript:".
     */
    public static function safeHref(string $url): bool
    {
        $compact = preg_replace('/[\x00-\x20\x7F]+/', '', $url) ?? '';
        if ($compact === '' || $compact !== trim($url)) {
            // A URL with spaces or control characters inside is refused.
            return false;
        }
        if (str_starts_with($compact, '#')) {
            return strlen($compact) > 1;
        }
        if (str_starts_with($compact, '/')) {
            return ! str_starts_with($compact, '//') && ! str_starts_with($compact, '/\\');
        }

        return (bool) preg_match('#^https?://[^/\s\\\\]+#i', $compact);
    }

    private static function rename(DOMElement $el, string $tag): DOMElement
    {
        $new = $el->ownerDocument->createElement($tag);
        foreach (iterator_to_array($el->attributes) as $attr) {
            $new->setAttribute($attr->name, $attr->value);
        }
        while ($el->firstChild) {
            $new->appendChild($el->firstChild);
        }
        $el->parentNode->replaceChild($new, $el);

        return $new;
    }

    private static function unwrap(DOMElement $el): void
    {
        $parent = $el->parentNode;
        while ($el->firstChild) {
            $parent->insertBefore($el->firstChild, $el);
        }
        $parent->removeChild($el);
    }
}
