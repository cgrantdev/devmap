<?php

namespace App\Support\VendorPage;

/**
 * What is left of the price table on /brand/{slug} (Advantage Collective
 * spec, Dec 7 2026, section 3). The table came off on Dec 15 2026 at the
 * agency's say-so, because the product grid already shows every price.
 * Its listing order still leads the grid and the ItemList ('lead'), and
 * SimilarVendors formats prices with money().
 */
final class PriceTable
{
    /**
     * Listings carrying $flag ('lead' for the default product order,
     * 'table' for single vials), most-listed compound and size first,
     * then product id.
     *
     * @param  array<int, array<string, mixed>>  $slice  PriceRanks::forBrand()
     * @return list<int>
     */
    public static function order(array $slice, string $flag = 'lead'): array
    {
        $entries = [];
        foreach ($slice as $id => $entry) {
            if (! empty($entry[$flag])) {
                $entries[] = [(int) $id, (int) ($entry['share'] ?? 0)];
            }
        }
        usort($entries, fn ($a, $b) => [$b[1], $a[0]] <=> [$a[1], $b[0]]);

        return array_column($entries, 0);
    }

    public static function money(string $symbol, float $amount): string
    {
        return $symbol.number_format($amount, 2);
    }
}
