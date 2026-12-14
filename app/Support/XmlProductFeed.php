<?php

namespace App\Support;

use SimpleXMLElement;

/**
 * Parses an XML product feed into rows, whatever its root shape:
 *   <products><product>...</product></products>       (native)
 *   <items><item>...</item></items>                    (generic)
 *   <rss><channel><item>...</g:*>...</item></channel>  (Google Merchant)
 *   <feed><entry>...</entry></feed>                    (Atom)
 *
 * Used by the vendor dashboard XML import, the daily XML feed sync
 * (SyncVendorFeeds) and product lists connected through the store check
 * (ProductListReader). Moved here from Vendor\ImportController, Dec 2026.
 */
final class XmlProductFeed
{
    /**
     * Returns [rows, diagnostic]. diagnostic describes what was seen, so a
     * 0-product import gives Julia something to act on. Throws on XML that
     * does not parse.
     *
     * @return array{0: list<array<string, string>>, 1: string}
     */
    public static function parse(string $xmlContent): array
    {
        libxml_use_internal_errors(true);
        $xml = new SimpleXMLElement($xmlContent, LIBXML_NOCDATA);

        $rows = [];
        $rootName = strtolower($xml->getName());

        // Track which shape matched so we can log/diagnose.
        $shape = null;

        // Native <products><product>
        if (isset($xml->product) && $xml->product->count() > 0) {
            $shape = 'native';
            foreach ($xml->product as $p) {
                $rows[] = [
                    'name' => (string) ($p->name ?? $p->title ?? ''),
                    'price' => (string) ($p->price ?? ''),
                    'sale_price' => (string) ($p->sale_price ?? $p->discount_price ?? ''),
                    'image_url' => (string) ($p->image ?? $p->image_url ?? ''),
                    'product_url' => (string) ($p->url ?? $p->link ?? ''),
                    'sku' => (string) ($p->sku ?? ''),
                    'size' => (string) ($p->size ?? $p->dosage ?? ''),
                    'stock_status' => (string) ($p->stock ?? $p->stock_status ?? ''),
                    'description' => (string) ($p->description ?? ''),
                ];
            }
        } elseif (isset($xml->item) && $xml->item->count() > 0) {
            $shape = 'items';
            foreach ($xml->item as $p) {
                $rows[] = [
                    'name' => (string) ($p->name ?? $p->title ?? ''),
                    'price' => (string) ($p->price ?? ''),
                    'sale_price' => (string) ($p->sale_price ?? $p->discount_price ?? ''),
                    'image_url' => (string) ($p->image ?? $p->image_url ?? ''),
                    'product_url' => (string) ($p->url ?? $p->link ?? ''),
                    'sku' => (string) ($p->sku ?? ''),
                    'size' => (string) ($p->size ?? ''),
                    'stock_status' => (string) ($p->stock ?? ''),
                    'description' => (string) ($p->description ?? ''),
                ];
            }
        } elseif (isset($xml->channel->item) && $xml->channel->item->count() > 0) {
            // Google Merchant / RSS 2.0 with <g:*> namespaced fields.
            // Sale prices: <g:sale_price> takes precedence over <g:price>
            // when present (Rudy Sep 22 — 5 Coastal products had
            // g:sale_price set to the discounted rate; we were ignoring
            // it and displaying regular price).
            $shape = 'google-merchant';
            foreach ($xml->channel->item as $p) {
                $g = $p->children('g', true);
                $rows[] = [
                    'name' => (string) ($g->title ?? $p->title ?? ''),
                    'price' => (string) ($g->price ?? ''),
                    'sale_price' => (string) ($g->sale_price ?? ''),
                    'image_url' => (string) ($g->image_link ?? ''),
                    'product_url' => (string) ($g->link ?? $p->link ?? ''),
                    'sku' => (string) ($g->id ?? ''),
                    'size' => (string) ($g->product_detail ?? ''),
                    'stock_status' => (string) ($g->availability ?? ''),
                    'description' => (string) ($g->description ?? $p->description ?? ''),
                ];
            }
        } elseif (isset($xml->entry) && $xml->entry->count() > 0) {
            $shape = 'atom';
            foreach ($xml->entry as $p) {
                $rows[] = [
                    'name' => (string) ($p->title ?? ''),
                    'price' => (string) ($p->price ?? ''),
                    'sale_price' => (string) ($p->sale_price ?? ''),
                    'image_url' => '',
                    'product_url' => (string) ($p->link['href'] ?? $p->link ?? ''),
                    'sku' => (string) ($p->id ?? ''),
                    'size' => '',
                    'stock_status' => '',
                    'description' => (string) ($p->summary ?? $p->content ?? ''),
                ];
            }
        }

        // Filter out rows missing the two required fields — name + price.
        $rows = array_values(array_filter($rows, fn ($r) => $r['name'] !== '' && $r['price'] !== ''));

        $diagnostic = $shape
            ? "Detected shape: {$shape} (root <{$rootName}>)"
            : "Could not detect a product feed shape. Root element was <{$rootName}> — expected <products> with <product> children. Download the template at /vendor/import/template.xml.";

        return [$rows, $diagnostic];
    }
}
