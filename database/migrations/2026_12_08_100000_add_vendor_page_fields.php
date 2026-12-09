<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor page rebuild (Advantage Collective spec, Dec 7 2026). New
 * nullable columns only: nothing is renamed, changed or filled in, and
 * every new field starts empty, so each new vendor-page block stays
 * hidden until someone fills it in.
 *
 * - vendor_settings.legal_name: the trust line under the H1. Admin, the
 *   SEO agency (Brand SEO) and the vendor (approved like city/region).
 * - vendor_settings.returns_summary: the similar vendors table, 120 chars.
 *   Same editors as legal_name.
 * - vendor_settings.reviews_summary: "What reviewers mention" under the
 *   Reputation cards, 200 chars. Admin and the SEO agency only.
 * - vendor_coas.product_id and batch: which listing a COA is for, and its
 *   batch, for the price table's "Latest COA" column. No foreign key, so
 *   removing a listing never touches its COA.
 *
 * Each source's "last checked" date lives in the existing
 * external_ratings_json entry for that source, so no column is needed.
 *
 * Every step checks first, so a partly applied run can be run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->addColumn('vendor_settings', 'legal_name', fn (Blueprint $t) => $t->string('legal_name', 160)->nullable());
        $this->addColumn('vendor_settings', 'returns_summary', fn (Blueprint $t) => $t->string('returns_summary', 120)->nullable());
        $this->addColumn('vendor_settings', 'reviews_summary', fn (Blueprint $t) => $t->string('reviews_summary', 200)->nullable());

        $this->addColumn('vendor_coas', 'product_id', fn (Blueprint $t) => $t->unsignedBigInteger('product_id')->nullable());
        $this->addColumn('vendor_coas', 'batch', fn (Blueprint $t) => $t->string('batch', 80)->nullable());
        if (Schema::hasColumn('vendor_coas', 'product_id') && ! Schema::hasIndex('vendor_coas', ['product_id'])) {
            Schema::table('vendor_coas', fn (Blueprint $t) => $t->index('product_id'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('vendor_coas', ['product_id'])) {
            Schema::table('vendor_coas', fn (Blueprint $t) => $t->dropIndex(['product_id']));
        }
        foreach (['vendor_coas' => ['batch', 'product_id'], 'vendor_settings' => ['reviews_summary', 'returns_summary', 'legal_name']] as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
    }

    private function addColumn(string $table, string $column, Closure $definition): void
    {
        if (! Schema::hasColumn($table, $column)) {
            Schema::table($table, fn (Blueprint $t) => $definition($t));
        }
    }
};
