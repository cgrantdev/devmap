<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Email me when prices drop" boxes on compare and coupon pages (Colin,
 * Dec 8 2026). One row per email address and thing watched; no account
 * needed.
 *
 * - kind compound: a compare page. baseline_usd_per_mg is the lowest
 *   price per mg when the alert started (or last fired).
 * - kind vendor: a coupon page. Price drops are read from
 *   product_price_snapshots since baseline_at; sales that went live since
 *   then count too. seen_boost_expires_at is the end time of the boosted
 *   code already running (or already emailed), so it is not sent again.
 *
 * Deleting a subscriber, compound or vendor deletes its alerts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('price_alerts')) {
            return;
        }

        Schema::create('price_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('newsletter_subscriber_id')->constrained('newsletter_subscribers')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->foreignId('product_category_id')->nullable()->constrained('product_categories')->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->cascadeOnDelete();
            $table->decimal('baseline_usd_per_mg', 12, 4)->nullable();
            $table->timestamp('baseline_at')->nullable();
            $table->timestamp('seen_boost_expires_at')->nullable();
            $table->timestamp('last_alerted_at')->nullable();
            $table->timestamps();

            $table->index(['kind', 'product_category_id']);
            $table->index(['kind', 'brand_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_alerts');
    }
};
