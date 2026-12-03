<?php

use App\Models\ProductCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Files Jupiter Peptides' and Summit Research's first import (4 Dec 2026,
 * 2026_12_04_150000) under the right compound.
 *
 * The importer files a new product under the longest category alias inside
 * its name. Two blends went under one of their compounds although blend
 * pages exist: Jupiter's "BPC-157 + TB-500 · 20 mg total" under BPC-157,
 * Summit's "CJC/Ipa 10mg" under Ipamorelin. Products whose compare page has
 * no alias for their name got no compound (Cerebrolysin, Cartalax, GLOW,
 * KLOW, PNC-27, Melanotan 2, Oxytocin, HCG, Acetic Acid Water, AHK-Cu).
 *
 * The rules match each vendor's own product names; a target that does not
 * resolve to an active compare category is skipped. A hidden row with no
 * compound is shown once it gets one. Same shape as
 * 2026_11_24_120000_capital_precision_labs_compounds.
 *
 * Aliases are added for names specific enough to file every vendor's
 * future imports ("glow" and "cartalax" are not: other products and a
 * blend contain those words). Products already filed for other vendors are
 * not changed here.
 *
 * down() restores each product's compound and visibility and the aliases.
 */
return new class extends Migration
{
    private const BACKUP_KEY = 'jupiter_summit_compounds_2026_12_04_backup';

    /** Brand slug => list of [name pattern, compare slug]. First match wins. */
    private const RULES = [
        'jupiter-peptides' => [
            ['~^BPC-157 \+ TB-500\b~i', 'bpc-157-tb-500'],
            ['~^GLOW\b~i', 'glow'],
            ['~^KLOW\b~i', 'klow-blend-ghk-cu-bpc-157-tb-500-kpv'],
            ['~^Cerebrolysin\b~i', 'cerebrolysin'],
            ['~^Cartalax\b~i', 'cartalax'],
            ['~^PNC-27\b~i', 'pnc-27'],
            ['~^Melanotan 2\b~i', 'melanotan-ii'],
            ['~^Oxytocin\b~i', 'oxytocin'],
            ['~^HCG\b~i', 'hcg'],
            ['~^Acetic Acid Water\b~i', 'acetic-acid'],
            ['~^Retatrutide\b~i', 'retatrutide'],
        ],
        'summit-research' => [
            ['~^CJC/Ipa\b~i', 'cjc-1295-ipamorelin'],
            ['~^AHK-Cu\b~i', 'ahk-cu'],
        ],
    ];

    /** Alias keyword => compare slug, for every vendor's future imports. */
    private const ALIASES = [
        'bpc-157 + tb-500' => 'bpc-157-tb-500',
        'cjc/ipa' => 'cjc-1295-ipamorelin',
        'klow' => 'klow-blend-ghk-cu-bpc-157-tb-500-kpv',
        'cerebrolysin' => 'cerebrolysin',
        'pnc-27' => 'pnc-27',
        'melanotan 2' => 'melanotan-ii',
        'oxytocin' => 'oxytocin',
        'hcg' => 'hcg',
        'acetic acid' => 'acetic-acid',
        'ahk-cu' => 'ahk-cu',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('brands') || ! Schema::hasTable('products') || ! Schema::hasTable('product_categories')) {
            return;
        }

        $uncategorizedIds = DB::table('product_categories')->where('slug', 'uncategorized')->pluck('id')->all();
        $targets = [];
        $resolve = function (string $slug) use (&$targets): ?int {
            return $targets[$slug] ??= ProductCategory::findForCompareSlug($slug)?->id;
        };

        $changed = [];
        foreach (self::RULES as $brandSlug => $rules) {
            $brandId = DB::table('brands')->where('slug', $brandSlug)->value('id');
            if (! $brandId) {
                continue;
            }

            $products = DB::table('products')->where('brand_id', $brandId)->get(['id', 'name', 'product_category_id', 'hidden']);
            foreach ($products as $product) {
                foreach ($rules as [$pattern, $slug]) {
                    if (preg_match($pattern, (string) $product->name) !== 1) {
                        continue;
                    }

                    $target = $resolve($slug);
                    if ($target === null) {
                        break; // No such compare page: leave the product as it is.
                    }

                    $current = $product->product_category_id === null ? null : (int) $product->product_category_id;
                    $wasUnfiled = $current === null || in_array($current, $uncategorizedIds, false);
                    $update = [];
                    if ($current !== $target) {
                        $update['product_category_id'] = $target;
                    }
                    if ((bool) $product->hidden && $wasUnfiled) {
                        $update['hidden'] = false;
                    }
                    if ($update !== []) {
                        $changed[$product->id] = ['product_category_id' => $current, 'hidden' => (bool) $product->hidden];
                        DB::table('products')->where('id', $product->id)->update($update + ['updated_at' => now()]);
                    }
                    break;
                }
            }
        }

        $aliases = [];
        if (Schema::hasTable('category_aliases')) {
            foreach (self::ALIASES as $keyword => $slug) {
                $categoryId = $resolve($slug);
                if ($categoryId === null) {
                    continue;
                }
                $previous = DB::table('category_aliases')->where('keyword', $keyword)->value('product_category_id');
                if ($previous !== null && (int) $previous === $categoryId) {
                    continue;
                }
                $aliases[$keyword] = $previous === null ? null : (int) $previous;
                DB::table('category_aliases')->updateOrInsert(
                    ['keyword' => $keyword],
                    ['product_category_id' => $categoryId, 'updated_at' => now(), 'created_at' => now()]
                );
            }
        }

        if (Schema::hasTable('settings') && ($changed !== [] || $aliases !== [])) {
            DB::table('settings')->updateOrInsert(
                ['key' => self::BACKUP_KEY],
                [
                    'value' => json_encode(['products' => $changed, 'aliases' => $aliases]),
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $backup = json_decode((string) DB::table('settings')->where('key', self::BACKUP_KEY)->value('value'), true);
        if (! is_array($backup)) {
            return;
        }

        foreach ($backup['products'] ?? [] as $id => $previous) {
            DB::table('products')->where('id', (int) $id)->update([
                'product_category_id' => $previous['product_category_id'],
                'hidden' => (bool) $previous['hidden'],
                'updated_at' => now(),
            ]);
        }

        foreach ($backup['aliases'] ?? [] as $keyword => $previous) {
            if ($previous === null) {
                DB::table('category_aliases')->where('keyword', $keyword)->delete();
            } else {
                DB::table('category_aliases')->where('keyword', $keyword)->update([
                    'product_category_id' => (int) $previous,
                    'updated_at' => now(),
                ]);
            }
        }

        DB::table('settings')->where('key', self::BACKUP_KEY)->delete();
    }
};
