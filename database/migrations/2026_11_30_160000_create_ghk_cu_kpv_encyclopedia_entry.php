<?php

use Database\Seeders\EncyclopediaCategoryCreateSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Creates the GHK-Cu + KPV encyclopedia category and post from the shell draft.
 *
 * No category matches LOWER(slug) ghk-cu-kpv, and the entry has no aliases,
 * so this creates an inactive category. /encyclopedia/ghk-cu-kpv stays 404
 * until someone activates it. An existing ghk-cu-kpv row is reused with
 * is_active left as stored. The post is filled only when its overview is
 * empty. Pemvidutide, hexarelin, cagrisema, and cbl-514 are already filled,
 * so this seeder run leaves those entries alone. No products, vendors,
 * prices, compare entries, aliases, redirects, or featured image are
 * written. Listings stay on their current categories, including GHK-Cu
 * rows and product 4249. The three-component ghk-cu-bpc-157-kpv category
 * is not modified. A second migrate is a no-op once the overview is filled.
 *
 * On a fresh migrate the shared seeder can insert this post from an
 * earlier migration, and the 14 Nov FAQ migration then archives those
 * FAQs. The seeder restores the six visible FAQs once if they are still
 * empty. A later run finds them set and writes nothing.
 *
 * down() does not delete the row or flip visibility. This migration adds
 * no column, so down() is a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaCategoryCreateSeeder)->run();
    }

    public function down(): void
    {
        // The encyclopedia row stays, active or not. See the class comment.
    }
};
