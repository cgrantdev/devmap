<?php

namespace App\Services\Catalog;

use App\Jobs\RunJsonLdIngestJob;
use App\Models\ScrapedProduct;
use App\Support\XmlProductFeed;
use Illuminate\Support\Facades\Log;

/**
 * Reads a vendor's product list into listings (the rows upsertStaged()
 * takes). The daily import (RunJsonFeedIngestJob) and the store check
 * (CatalogCheck) both read lists here, so the preview a vendor sees is
 * what gets imported.
 *
 * A list can be JSON, CSV (a Google Sheet too) or XML, in our published
 * format (/vendors/integration) or the vendor's own. Fields are found by
 * their usual names in any spelling ("in_stock", "inStock", "In Stock"):
 * a name or title, a price (also "priceCad"), a sale price, a link, a
 * photo, a size, stock and a SKU. A product with sizes lists each size:
 *
 *   Ours:      { "products": [ { "external_id", "name", "url", "price",
 *                "sale_price", "image_url", "in_stock", "size_mg",
 *                "variants": [ { "external_id", "price", "size_mg", ... } ] } ] }
 *   Variant-keyed (Instant Peptides): variants of { size, unit, price,
 *                pack_qty, in_stock, form }, read as they always were.
 *   Their own: ThePeptide.ca's { title, url, variants: [ { title:
 *                "10mg (5mg+5mg)", mg, priceCad, inStock, sku } ] }.
 *   Shopify:   /products.json (handle, variants with option titles,
 *                compare_at_price, available).
 *
 * Each size gets its own link (the vendor's, or the product page with
 * ?variant= or #size), because promote() matches a listing by its link.
 * A list with a row per size and one link for the product gets the same
 * (withOwnLinks()).
 */
final class ProductListReader
{
    private const NAME = ['name', 'title', 'productname', 'producttitle', 'product', 'itemname'];

    private const URL = ['url', 'producturl', 'link', 'permalink', 'productlink', 'pageurl', 'href'];

    private const PRICE = ['price', 'regularprice', 'listprice', 'retailprice', 'unitprice'];

    private const SALE = ['saleprice', 'discountprice', 'specialprice', 'offerprice', 'promoprice'];

    private const COMPARE_AT = ['compareatprice', 'compareprice', 'wasprice', 'originalprice'];

    private const STOCK = ['instock', 'stockstatus', 'available', 'isinstock', 'availability', 'stock', 'inventorystatus'];

    private const QUANTITY = ['inventory', 'inventoryquantity', 'stockquantity', 'qty', 'quantity'];

    private const DESCRIPTION = ['description', 'shortdescription', 'summary', 'bodyhtml'];

    private const SIZE = ['sizemg', 'size', 'dose', 'dosage', 'strength'];

    private const AMOUNT = ['mg', 'mgpervial', 'amountmg', 'contentmg'];

    private const LABEL = ['title', 'name', 'label', 'option1', 'variant', 'variantname', 'option'];

    private const PHOTO = ['imageurl', 'image', 'thumbnail', 'imagelink', 'img', 'featuredimage', 'mainimage', 'picture', 'photo'];

    private const VARIANTS = ['variants', 'sizes', 'skus'];

    /** Keys holding the product list in a JSON object, in order. */
    private const LIST_KEYS = ['products', 'items', 'catalog', 'catalogue', 'data', 'results', 'entries'];

    private const CURRENCIES = 'usd|cad|eur|gbp|aud|nzd|chf|sek|nok|dkk|pln|czk|huf|jpy';

    /** @param  string|null  $origin  The store's https://host, for relative links and Shopify handles. */
    public function __construct(private ?string $origin = null) {}

    /**
     * The products in a fetched list. Null when the body is not a list
     * (an HTML page). A list we could not find products in has none.
     *
     * @return array{format: string, products: list<array<string, mixed>>, total_pages: int|null, currency: string|null, note: string|null}|null
     */
    public static function decode(string $body, ?string $contentType = null): ?array
    {
        $text = ltrim($body, "\xEF\xBB\xBF \t\r\n");
        $type = strtolower((string) $contentType);
        if ($text === '') {
            return null;
        }

        $head = strtolower(substr($text, 0, 5000));
        if (str_contains($type, 'html') || preg_match('~<(!doctype\s+html|html|head|body)[\s>]~', $head) === 1) {
            return null;
        }

        if ($text[0] === '{' || $text[0] === '[' || str_contains($type, 'json')) {
            $json = json_decode($text, true);
            if (!is_array($json)) {
                return ['format' => 'json', 'products' => [], 'total_pages' => null, 'currency' => null,
                    'note' => 'The file is not valid JSON.'];
            }

            return ['format' => 'json'] + self::fromJson($json);
        }

        if ($text[0] === '<') {
            if (preg_match('~<(urlset|sitemapindex)[\s>]~i', substr($text, 0, 2000)) === 1) {
                return ['format' => 'sitemap', 'products' => [], 'total_pages' => null, 'currency' => null, 'note' => null];
            }
            try {
                [$rows, $diagnostic] = XmlProductFeed::parse($text);
            } catch (\Throwable) {
                return ['format' => 'xml', 'products' => [], 'total_pages' => null, 'currency' => null,
                    'note' => 'The file is not valid XML.'];
            }
            $products = array_map(fn (array $row) => [
                'name' => $row['name'],
                'url' => $row['product_url'],
                'price' => $row['price'],
                'sale_price' => $row['sale_price'],
                'image_url' => $row['image_url'],
                'sku' => $row['sku'],
                'size' => $row['size'],
                'stock_status' => $row['stock_status'],
                'description' => $row['description'],
            ], $rows);

            return ['format' => 'xml', 'products' => $products, 'total_pages' => null, 'currency' => null,
                'note' => $products === [] ? $diagnostic : null];
        }

        $rows = self::csvRows($text);
        if ($rows !== null) {
            return ['format' => 'csv', 'products' => $rows, 'total_pages' => null, 'currency' => null,
                'note' => $rows === [] ? 'The spreadsheet has no rows under its header.' : null];
        }

        return null;
    }

    /**
     * Listings for the products, each in the shape upsertStaged() takes.
     *
     * @param  list<mixed>  $products
     * @return list<array<string, mixed>>
     */
    public function listings(array $products): array
    {
        $rows = [];
        // Rows the list gives one per record, with the link as the list has it.
        $plain = [];
        $skipped = 0;
        foreach ($products as $product) {
            if (!is_array($product)) {
                continue;
            }

            // A product in a shape we did not expect is skipped; the rest
            // of the list still imports.
            try {
                $variants = $this->variantsOf($product);
                if ($variants !== null) {
                    $more = self::isVariantKeyed($variants)
                        ? $this->variantKeyedRows($product, $variants)
                        : $this->variantRows($product, $variants);
                    array_push($rows, ...$more);

                    continue;
                }

                $row = $this->productRow($product);
                if ($row !== null) {
                    $plain[] = count($rows);
                    $rows[] = $row;
                }
            } catch (\Throwable $e) {
                $skipped++;
                if ($skipped === 1) {
                    Log::warning('Product list: a product could not be read', ['error' => $e->getMessage()]);
                }
            }
        }

        return self::withUniqueIds(self::withOwnLinks($rows, $plain));
    }

    /**
     * Why a list gave no listings, in plain words, from its first record:
     * no name, no price. Null when nothing obvious is missing.
     *
     * @param  list<mixed>  $products
     */
    public function whatIsMissing(array $products): ?string
    {
        $first = null;
        foreach ($products as $product) {
            if (is_array($product)) {
                $first = $product;
                break;
            }
        }
        if ($first === null) {
            return 'The list has no products in it.';
        }

        $missing = [];
        if ($this->text($first, self::NAME) === null) {
            $missing[] = 'a product name (a "name" or "title" column)';
        }
        $variants = $this->variantsOf($first);
        [$price, $sale] = $this->prices($variants[0] ?? $first);
        if ($price === null && $sale === null) {
            $missing[] = 'a price (a "price" column, a plain number)';
        }

        return $missing === [] ? null : 'Each product needs '.implode(' and ', $missing).'.';
    }

    /**
     * What a JSON product list holds: the products (under "products",
     * "items", "data"… or the whole list), its page count and currency.
     *
     * @return array{products: list<array<string, mixed>>, total_pages: int|null, currency: string|null, note: string|null}
     */
    private static function fromJson(array $json): array
    {
        // A list of records, or records keyed by id ({ "761": {...} }).
        $records = function (mixed $value): ?array {
            if (!is_array($value)) {
                return null;
            }
            if ($value === []) {
                return [];
            }
            $first = reset($value);

            return is_array($first) ? array_values($value) : null;
        };

        $products = null;
        if (array_is_list($json)) {
            $products = $records($json);
        } else {
            foreach (self::LIST_KEYS as $key) {
                $value = $json[$key] ?? null;
                // { "data": { "products": [...] } }
                if (is_array($value) && !array_is_list($value)) {
                    foreach (self::LIST_KEYS as $inner) {
                        if (array_key_exists($inner, $value) && ($nested = $records($value[$inner])) !== null) {
                            $products = $nested;
                            break 2;
                        }
                    }
                }
                if (array_key_exists($key, $json) && ($found = $records($value)) !== null) {
                    $products = $found;
                    break;
                }
            }
            // Records keyed by id at the top level.
            if ($products === null && count(array_filter($json, 'is_array')) === count($json)) {
                $products = $records($json);
            }
        }

        $meta = is_array($json['meta'] ?? null) ? $json['meta'] : [];
        $pages = $json['total_pages'] ?? $json['totalPages'] ?? $meta['total_pages'] ?? $meta['totalPages'] ?? null;
        $currency = $json['currency'] ?? $meta['currency'] ?? null;

        return [
            'products' => $products ?? [],
            'total_pages' => is_numeric($pages) ? (int) $pages : null,
            'currency' => is_string($currency) && preg_match('~^[A-Za-z]{3}$~', $currency) === 1 ? strtoupper($currency) : null,
            'note' => $products === null ? 'We could not find a list of products in the file.' : null,
        ];
    }

    /**
     * A spreadsheet's rows keyed by its header row. Null when the text has
     * no header row with at least two columns.
     *
     * @return list<array<string, string>>|null
     */
    private static function csvRows(string $text): ?array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $firstLine = (string) strtok($text, "\n");
        $counts = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")];
        arsort($counts);
        $delimiter = (string) array_key_first($counts);
        if ($counts[$delimiter] === 0) {
            return null;
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return null;
        }
        fwrite($handle, $text);
        rewind($handle);

        $header = fgetcsv($handle, null, $delimiter, '"', '');
        if (!is_array($header) || count(array_filter($header, fn ($cell) => trim((string) $cell) !== '')) < 2) {
            fclose($handle);

            return null;
        }
        $header = array_map(fn ($cell) => trim((string) $cell), $header);

        $rows = [];
        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            if (!is_array($cells) || count(array_filter($cells, fn ($cell) => trim((string) $cell) !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($header as $i => $column) {
                if ($column !== '') {
                    $row[$column] = trim((string) ($cells[$i] ?? ''));
                }
            }
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    /** One listing for a product without sizes. */
    private function productRow(array $p): ?array
    {
        $name = $this->text($p, self::NAME);
        if ($name === null) {
            return null;
        }
        [$price, $sale] = $this->prices($p);
        if ($price === null && $sale === null) {
            return null;
        }
        $url = $this->productUrl($p);

        // A WooCommerce variation flattened into the feed keeps its own key
        // (Certa Peptides); else the product's id, the key our format
        // documents, a SKU, the link, the name.
        $externalId = !empty($p['variation_id'])
            ? ($p['product_id'] ?? '').'-v'.$p['variation_id']
            : ($this->scalar($p, ['id']) ?? $this->scalar($p, ['productid']) ?? $this->scalar($p, ['externalid'])
                ?? $this->scalar($p, ['sku']) ?? $url ?? $name);

        $dose = $this->doseOf($p);

        return [
            'source_type' => ScrapedProduct::SOURCE_JSON_FEED,
            'external_id' => (string) $externalId,
            'source_url' => $url,
            'name' => self::withSize($name, $dose),
            'description' => $this->description($p),
            'price' => $price,
            'discount_price' => $sale,
            'image_url' => $this->photo($p),
            'stock_status' => $this->stock($p),
            'dosage' => $dose,
            'raw_data' => $p,
        ];
    }

    /**
     * Instant Peptides' variants ({ size, unit, price, pack_qty, in_stock,
     * form }): "Parent — 5mg · Capsule · × 3 pack", keyed by size, unit,
     * form and pack.
     *
     * @return list<array<string, mixed>>
     */
    private function variantKeyedRows(array $p, array $variants): array
    {
        $rows = [];
        $image = $this->photo($p);
        $productUrl = $this->productUrl($p);
        $part = fn (mixed $value, string $blank = '') => is_scalar($value) ? (string) $value : $blank;
        foreach ($variants as $v) {
            $size = self::sizeAndUnit($v);
            $price = self::amount($v['price'] ?? null);
            $sale = self::amount($v['sale_price'] ?? null);
            if ($price === null && $sale === null) {
                continue;
            }
            $name = self::variantKeyedName($p, $v);

            $url = is_string($v['url'] ?? null) && $v['url'] !== '' ? $v['url'] : $productUrl;
            if (is_string($url) && count($variants) > 1 && $url === $productUrl) {
                $url = self::withFragment($url, $size ?: (string) $name);
            }

            $rows[] = [
                'source_type' => ScrapedProduct::SOURCE_JSON_FEED,
                'external_id' => implode('|', [
                    $part($p['id'] ?? $p['url'] ?? $p['name'] ?? 'p', 'p'),
                    $part($v['size'] ?? ''),
                    $part($v['unit'] ?? ''),
                    $part($v['form'] ?? ''),
                    $part($v['pack_qty'] ?? 1, '1'),
                ]),
                'source_url' => $url,
                'name' => $name,
                'description' => $this->description($p),
                'price' => $price,
                'discount_price' => $sale,
                'image_url' => $image,
                'stock_status' => self::stockStatus($v['in_stock'] ?? null),
                'dosage' => $size,
                'raw_data' => ['parent' => $this->text($p, self::NAME), 'variant' => $v, 'size' => $size],
            ];
        }

        return $rows;
    }

    /**
     * Any other product with sizes: our format (size_mg), ThePeptide.ca
     * ("10mg (5mg+5mg)", mg), Shopify (option titles). The product name
     * plus the size when the name does not give it: "Retatrutide 10mg",
     * "CJC-1295 + Ipamorelin 10mg — 5mg/5mg".
     *
     * @return list<array<string, mixed>>
     */
    private function variantRows(array $p, array $variants): array
    {
        $productName = $this->text($p, self::NAME);
        if ($productName === null) {
            return [];
        }
        $productUrl = $this->productUrl($p);
        $shopify = $productUrl !== null && $this->text($p, self::URL) === null && $this->scalar($p, ['handle']) !== null;
        $several = count($variants) > 1;
        $productKey = $this->scalar($p, ['id']) ?? $this->scalar($p, ['externalid']) ?? $productUrl ?? $productName;

        $rows = [];
        foreach ($variants as $i => $v) {
            $label = $this->label($v);
            $size = $this->variantSize($v, $label) ?? ($several ? null : RunJsonLdIngestJob::sizeFromName($productName));
            [$price, $sale] = $this->prices($v);
            if ($price === null && $sale === null) {
                [$price, $sale] = $several ? [null, null] : $this->prices($p);
            }
            if ($price === null && $sale === null) {
                continue;
            }

            $url = $this->productUrl($v) ?? $productUrl;
            if ($several && $url !== null && $url === $productUrl) {
                $variantId = $this->scalar($v, ['id']);
                $url = $shopify && $variantId !== null
                    ? $url.(str_contains($url, '?') ? '&' : '?').'variant='.rawurlencode($variantId)
                    : self::withFragment($url, $size ?? $this->scalar($v, ['sku']) ?? $label ?? (string) ($i + 1));
            }

            $sku = $this->scalar($v, ['sku']);
            $variantId = $this->scalar($v, ['id']);
            $externalId = $this->scalar($v, ['externalid'])
                ?? $sku
                ?? ($variantId !== null ? ($shopify ? 'shopify-'.$variantId : $variantId) : null)
                ?? $productKey.'|'.($size ?? $label ?? ($i + 1));

            $rows[] = [
                'source_type' => ScrapedProduct::SOURCE_JSON_FEED,
                'external_id' => (string) $externalId,
                'source_url' => $url,
                'name' => self::withSize($productName, $size ?? ($several ? $label : null)),
                'description' => $this->description($p),
                'price' => $price,
                'discount_price' => $sale,
                'image_url' => $this->photo($v) ?? $this->photo($p),
                'stock_status' => $this->stock($v) ?? $this->stock($p),
                'dosage' => $size,
                'raw_data' => ['parent' => $productName, 'variant' => $v, 'size' => $size],
            ];
        }

        return $rows;
    }

    /** The product's sizes, when it lists them as records. */
    private function variantsOf(array $p): ?array
    {
        foreach (self::VARIANTS as $key) {
            $value = $this->value($p, [$key]);
            if (is_array($value) && array_is_list($value)) {
                $records = array_values(array_filter($value, 'is_array'));
                if ($records !== []) {
                    return $records;
                }
            }
        }

        return null;
    }

    /** Instant Peptides' shape: variants keyed by size and unit, pack or form. */
    private static function isVariantKeyed(array $variants): bool
    {
        foreach ($variants as $v) {
            if (array_key_exists('size', $v) || array_key_exists('unit', $v)
                || array_key_exists('pack_qty', $v) || array_key_exists('form', $v)) {
                return true;
            }
        }

        return false;
    }

    /** "500mcg" or "5mg/5mg" from { size, unit }. */
    private static function sizeAndUnit(array $variant): ?string
    {
        $size = is_scalar($variant['size'] ?? null) ? trim((string) $variant['size']) : '';
        $unit = is_scalar($variant['unit'] ?? null) ? trim((string) $variant['unit']) : '';
        if ($size === '' || $size === '0') {
            return null;
        }

        return $size.$unit;
    }

    /** "Parent — 5mg · Capsule · × 3 pack". */
    private static function variantKeyedName(array $product, array $variant): ?string
    {
        $base = is_scalar($product['name'] ?? null) ? (string) $product['name'] : '';
        $size = self::sizeAndUnit($variant);
        $form = is_string($variant['form'] ?? null) ? $variant['form'] : null;
        $packQty = is_numeric($variant['pack_qty'] ?? null) ? (int) $variant['pack_qty'] : 1;

        $parts = array_filter([
            $size,
            $form && strtolower($form) !== 'peptide' ? ucfirst($form) : null,
            $packQty > 1 ? "× {$packQty} pack" : null,
        ]);

        if (empty($parts)) {
            return $base;
        }

        return trim($base.' — '.implode(' · ', $parts));
    }

    /**
     * A size's label, unless it is Shopify's "Default Title" for a
     * product with one size.
     */
    private function label(array $variant): ?string
    {
        $label = $this->text($variant, self::LABEL);
        if ($label === null || preg_match('~^default( title)?$~i', $label) === 1) {
            return null;
        }

        return $label;
    }

    /**
     * A size's amount: its size field ("10mg"), its label ("10mg (5mg+5mg)"
     * gives the parts, 5mg/5mg), its amount in mg, or the end of its SKU
     * ("GLOW-70MG").
     */
    private function variantSize(array $v, ?string $label): ?string
    {
        $given = $this->value($v, self::SIZE);
        if (is_numeric($given) && (float) $given > 0) {
            return self::number((float) $given).'mg';
        }
        if (is_string($given) && trim($given) !== '') {
            return RunJsonLdIngestJob::sizeFromName(trim($given)) ?? trim($given);
        }

        if ($label !== null) {
            if (preg_match('~\(([^()]*\d[^()]*)\)\s*$~', $label, $m) === 1) {
                $parts = RunJsonLdIngestJob::sizeFromName(trim($m[1]));
                if ($parts !== null && str_contains($parts, '/')) {
                    return $parts;
                }
            }
            $fromLabel = RunJsonLdIngestJob::sizeFromName($label);
            if ($fromLabel !== null) {
                return $fromLabel;
            }
        }

        $amount = $this->value($v, self::AMOUNT);
        if (is_numeric($amount) && (float) $amount > 0) {
            $unit = $this->scalar($v, ['unit']);
            $unit = $unit !== null ? strtolower($unit) : '';

            return self::number((float) $amount).($unit !== '' ? $unit : 'mg');
        }

        $sku = $this->scalar($v, ['sku']);

        return $sku !== null ? RunJsonLdIngestJob::sizeFromUrl('/'.$sku) : null;
    }

    /**
     * A product's size: a dose or size field (Certa Peptides), an amount
     * and unit (Peptix USA: "mg_per_vial": 100, "unit": "mg"), or a Dosage,
     * Size or Strength attribute with one option ("100 MG"). An attribute
     * with several options lists every size of the product.
     */
    private function doseOf(array $product): ?string
    {
        $dose = $this->value($product, ['dose', 'size']);
        if (is_scalar($dose) && !is_bool($dose) && trim((string) $dose) !== '') {
            return is_numeric($dose) ? self::number((float) $dose).'mg' : trim((string) $dose);
        }
        $given = $this->value($product, ['sizemg', 'dosage', 'strength']);
        if (is_numeric($given) && (float) $given > 0) {
            return self::number((float) $given).'mg';
        }
        if (is_string($given) && trim($given) !== '') {
            return trim($given);
        }

        $amount = $this->value($product, ['mgpervial', 'mg', 'amountmg', 'contentmg']);
        if (is_numeric($amount) && (float) $amount > 0) {
            $unit = $this->scalar($product, ['unit']);
            $unit = $unit !== null ? strtolower($unit) : '';

            return self::number((float) $amount).($unit !== '' ? $unit : 'mg');
        }

        $attributes = is_array($product['attributes'] ?? null) ? $product['attributes'] : [];
        foreach ($attributes as $attribute) {
            if (!is_array($attribute) || !is_array($attribute['options'] ?? null) || count($attribute['options']) !== 1) {
                continue;
            }
            $label = is_scalar($attribute['name'] ?? null) ? strtolower(trim((string) $attribute['name'])) : '';
            $option = reset($attribute['options']);
            if (in_array($label, ['dosage', 'size', 'strength'], true) && is_string($option)
                && preg_match('~^\s*(\d+(?:\.\d+)?)\s*(mcg|mg|g|iu|ml)\s*$~i', $option, $m) === 1) {
                return $m[1].strtolower($m[2]);
            }
        }

        return null;
    }

    /**
     * Price and sale price. A sale shows as a lower current price with a
     * regular price (on_sale), or a compare-at price above the price
     * (Shopify).
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function prices(array $item): array
    {
        $regular = self::amount($this->value($item, ['regularprice']));
        $price = self::amount($this->value($item, ['price'])) ?? $regular
            ?? self::amount($this->value($item, ['listprice', 'retailprice', 'unitprice']))
            ?? self::amount($this->currencyPrice($item, ''));
        $sale = self::amount($this->value($item, self::SALE)) ?? self::amount($this->currencyPrice($item, 'sale'));

        if ($sale === null && !empty($item['on_sale']) && $regular !== null && $price !== null && $price < $regular) {
            $sale = $price;
            $price = $regular;
        }
        $compare = self::amount($this->value($item, self::COMPARE_AT));
        if ($sale === null && $compare !== null && $price !== null && $compare > $price) {
            $sale = $price;
            $price = $compare;
        }
        // WooCommerce-style: price is what you pay today, the regular
        // price is higher and the sale price repeats today's price.
        if ($sale !== null && $regular !== null && $price !== null && $regular > $sale && $price <= $sale) {
            $price = $regular;
        }
        if ($sale !== null && $price !== null && $sale >= $price) {
            $sale = null;
        }

        return [$price, $sale];
    }

    /** "priceCad", "price_usd", "salePriceEur": a price named with its currency. */
    private function currencyPrice(array $item, string $prefix): mixed
    {
        foreach ($item as $key => $value) {
            if (preg_match('~^'.$prefix.'price('.self::CURRENCIES.')$~', self::key((string) $key)) === 1) {
                return $value;
            }
        }

        return null;
    }

    /** The product page: a link field, made absolute, or a Shopify handle. */
    private function productUrl(array $item): ?string
    {
        $url = $this->text($item, self::URL);
        if ($url !== null) {
            if (str_starts_with($url, '//')) {
                return 'https:'.$url;
            }
            if (str_starts_with($url, '/') && $this->origin !== null) {
                return rtrim($this->origin, '/').$url;
            }

            return preg_match('~^https?://~i', $url) === 1 ? $url : null;
        }

        $handle = $this->scalar($item, ['handle']);

        return $handle !== null && $this->origin !== null
            ? rtrim($this->origin, '/').'/products/'.rawurlencode($handle)
            : null;
    }

    /**
     * The photo: image_url, image, thumbnail or the first of images[]
     * ({src} or a link), and the other usual names.
     */
    private function photo(array $item): ?string
    {
        $images = $this->value($item, ['images']);
        $first = is_array($images) ? (array_values($images)[0] ?? null) : null;
        $candidates = [$item['image_url'] ?? null, $item['image'] ?? null, $item['thumbnail'] ?? null,
            is_array($first) ? ($first['src'] ?? $first['url'] ?? null) : $first];
        foreach (self::PHOTO as $key) {
            $candidates[] = $this->value($item, [$key]);
        }
        foreach ($candidates as $candidate) {
            if (is_array($candidate)) {
                $candidate = $candidate['src'] ?? $candidate['url'] ?? null;
            }
            if (is_string($candidate) && trim($candidate) !== '') {
                $photo = trim($candidate);

                return str_starts_with($photo, '//') ? 'https:'.$photo : $photo;
            }
        }

        return null;
    }

    private function description(array $item): ?string
    {
        $text = $this->text($item, self::DESCRIPTION);
        if ($text === null) {
            return null;
        }
        $plain = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $plain !== '' ? $plain : null;
    }

    /** In or out of stock from a stock field, else from a quantity. */
    private function stock(array $item): ?string
    {
        foreach (self::STOCK as $key) {
            $status = self::stockStatus($this->value($item, [$key]));
            if ($status !== null) {
                return $status;
            }
        }
        $quantity = $this->value($item, self::QUANTITY);

        return is_numeric($quantity) ? ((float) $quantity > 0 ? 'in_stock' : 'out_of_stock') : null;
    }

    /**
     * "in_stock" or "out_of_stock" from true/false, 1/0, "instock", "In
     * stock", "Sold out", "https://schema.org/OutOfStock". Null for
     * anything else (backorder, pre-order, blank).
     */
    public static function stockStatus(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_bool($raw)) {
            return $raw ? 'in_stock' : 'out_of_stock';
        }
        if (is_int($raw) || is_float($raw)) {
            return $raw > 0 ? 'in_stock' : 'out_of_stock';
        }
        if (!is_string($raw)) {
            return null;
        }
        $word = (string) preg_replace('~[^a-z0-9]~', '', strtolower((string) preg_replace('~^https?://schema\.org/~i', '', trim($raw))));
        if (in_array($word, ['true', 'yes', 'y', '1', 'instock', 'available', 'limitedavailability', 'onlineonly', 'instoreonly'], true)) {
            return 'in_stock';
        }
        if (in_array($word, ['false', 'no', 'n', '0', 'outofstock', 'unavailable', 'soldout', 'discontinued', 'notavailable'], true)) {
            return 'out_of_stock';
        }

        return null;
    }

    /**
     * A price as a number: 49.99, "49.99", "$49.99", "49,99 €",
     * "1,299.00", "15.00 USD". Null for blank, zero or no number.
     */
    public static function amount(mixed $raw): ?float
    {
        if (is_int($raw) || is_float($raw)) {
            return $raw > 0 ? round((float) $raw, 2) : null;
        }
        if (!is_string($raw)) {
            return null;
        }
        $text = (string) preg_replace('~[^\d.,]~', '', $raw);
        if ($text === '' || preg_match('~\d~', $text) !== 1) {
            return null;
        }
        if (str_contains($text, ',') && str_contains($text, '.')) {
            $text = strrpos($text, ',') > strrpos($text, '.')
                ? str_replace(',', '.', str_replace('.', '', $text))
                : str_replace(',', '', $text);
        } elseif (str_contains($text, ',')) {
            $text = preg_match('~,\d{1,2}$~', $text) === 1 ? str_replace(',', '.', $text) : str_replace(',', '', $text);
        }
        $value = (float) $text;

        return $value > 0 ? round($value, 2) : null;
    }

    /**
     * The name with its size added when the name does not give it
     * already ("BPC-157 10 mg" and "10mg"): "Retatrutide — 10mg".
     */
    public static function withSize(?string $name, ?string $size): ?string
    {
        if ($name === null || trim($name) === '') {
            return null;
        }
        if ($size === null || trim($size) === '') {
            return $name;
        }
        $squash = fn (string $text) => strtolower(str_replace(' ', '', $text));
        if (str_contains($squash($name), $squash($size))) {
            return $name;
        }

        return trim($name).' — '.trim($size);
    }

    /** "10", "2.5" for a number, without trailing zeros. */
    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    private static function withFragment(string $url, string $label): string
    {
        $fragment = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($label)), '-');
        if ($fragment === '') {
            return $url;
        }

        return $url.(str_contains($url, '#') ? '-' : '#').$fragment;
    }

    /**
     * A list with a row for each size but one link for the product (Blank
     * Peptides, Pioneer, Dec 2026): every size after the first gets its
     * own link, the product page with #size. promote() matches a listing
     * by its link, so the sizes otherwise overwrite one listing in turn
     * and it shows the first size at the last size's price. The first row
     * keeps the product's link, and with it any listing that link already
     * has. Rows are told apart by size, else by name; rows that share both
     * keep one link.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<int>  $plain  The rows to look at: one per record of the list.
     * @return list<array<string, mixed>>
     */
    private static function withOwnLinks(array $rows, array $plain): array
    {
        $sharing = [];
        foreach ($plain as $i) {
            $url = $rows[$i]['source_url'] ?? null;
            if (is_string($url) && $url !== '') {
                $sharing[$url][] = $i;
            }
        }

        $slug = fn (mixed $value) => is_scalar($value)
            ? trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $value)), '-')
            : '';
        foreach ($sharing as $url => $indexes) {
            if (count($indexes) < 2) {
                continue;
            }
            $sizes = array_map(fn (int $i) => $slug($rows[$i]['dosage'] ?? null), $indexes);
            $bySize = !in_array('', $sizes, true) && count(array_unique($sizes)) === count($sizes);
            $labels = $bySize ? $sizes : array_map(fn (int $i) => $slug($rows[$i]['name'] ?? null), $indexes);
            if (count(array_unique($labels)) < 2) {
                continue;
            }
            foreach ($indexes as $n => $i) {
                if ($labels[$n] === $labels[0]) {
                    continue; // the first row, and any row like it
                }
                $link = self::withFragment($url, substr($labels[$n], 0, 60));
                // products.product_url holds 255 characters.
                if (strlen($link) <= 255) {
                    $rows[$i]['source_url'] = $link;
                }
            }
        }

        return $rows;
    }

    /**
     * Listings keep distinct keys: a key two sizes share (a SKU reused
     * across sizes) gets the size added, so one does not overwrite the
     * other in staging.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function withUniqueIds(array $rows): array
    {
        $seen = [];
        foreach ($rows as $i => $row) {
            $id = (string) ($row['external_id'] ?? '');
            if ($id === '') {
                continue;
            }
            if (isset($seen[$id])) {
                $suffix = (string) ($row['dosage'] ?? '') !== '' ? (string) $row['dosage'] : (string) ($i + 1);
                $candidate = $id.'|'.$suffix;
                $n = 2;
                while (isset($seen[$candidate])) {
                    $candidate = $id.'|'.$suffix.'-'.$n++;
                }
                $rows[$i]['external_id'] = $candidate;
                $id = $candidate;
            }
            $seen[$id] = true;
        }

        return $rows;
    }

    /** "In Stock", "in_stock", "inStock" → "instock". */
    private static function key(string $key): string
    {
        return (string) preg_replace('~[^a-z0-9]~', '', strtolower($key));
    }

    /**
     * The first value among the fields named $names (in our spelling),
     * skipping blanks.
     *
     * @param  list<string>  $names
     */
    private function value(array $item, array $names): mixed
    {
        $byKey = [];
        foreach ($item as $key => $value) {
            $byKey[self::key((string) $key)] ??= $value;
        }
        foreach ($names as $name) {
            $value = $byKey[$name] ?? null;
            if ($value !== null && $value !== '' && $value !== []) {
                return $value;
            }
        }

        return null;
    }

    /** @param  list<string>  $names */
    private function text(array $item, array $names): ?string
    {
        foreach ($names as $name) {
            $value = $this->value($item, [$name]);
            if (is_scalar($value) && !is_bool($value) && trim((string) $value) !== '') {
                return html_entity_decode(trim((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return null;
    }

    /** @param  list<string>  $names */
    private function scalar(array $item, array $names): ?string
    {
        $value = $this->value($item, $names);

        return is_scalar($value) && !is_bool($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
