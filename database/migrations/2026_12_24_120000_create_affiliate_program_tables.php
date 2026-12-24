<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables behind /admin/affiliates: what each affiliate program reports
 * back to us. Filled by `php artisan affiliates:sync` (GoAffPro today).
 *
 *   affiliate_connections  the API key for each program, encrypted
 *   affiliate_stores   one row per store our affiliate account is enrolled in
 *   affiliate_orders   orders the store credited to us
 *   affiliate_visits   visits the store logged from our links
 *   affiliate_payouts  payments the store made to us
 *
 * `raw` keeps each row as the program sent it, so a field we don't read
 * yet is not lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_connections', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 32)->unique();
            // Encrypted by the model's cast. Never store a raw key.
            $table->text('token');
            $table->foreignId('saved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('affiliate_stores', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 32);
            $table->string('external_id', 64);
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('name')->nullable();
            $table->string('website')->nullable();
            $table->string('status', 32)->nullable();
            $table->string('currency', 8)->nullable();
            $table->string('ref_code')->nullable();
            $table->text('referral_link')->nullable();
            $table->string('coupon_code')->nullable();
            $table->json('stats')->nullable();
            $table->json('raw')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->text('sync_error')->nullable();
            $table->timestamps();

            $table->unique(['platform', 'external_id']);
        });

        Schema::create('affiliate_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_store_id')->constrained('affiliate_stores')->cascadeOnDelete();
            $table->string('external_id', 64);
            $table->string('number')->nullable();
            $table->decimal('total', 12, 2)->nullable();
            $table->decimal('subtotal', 12, 2)->nullable();
            $table->decimal('commission', 12, 2)->nullable();
            $table->string('currency', 8)->nullable();
            $table->string('sub_id')->nullable();
            $table->timestamp('ordered_at')->nullable()->index();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['affiliate_store_id', 'external_id']);
        });

        Schema::create('affiliate_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_store_id')->constrained('affiliate_stores')->cascadeOnDelete();
            $table->string('external_id', 64);
            $table->text('landing_url')->nullable();
            // The order this visit ended in, when there was one.
            $table->string('order_external_id', 64)->nullable();
            $table->timestamp('visited_at')->nullable()->index();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['affiliate_store_id', 'external_id']);
        });

        Schema::create('affiliate_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_store_id')->constrained('affiliate_stores')->cascadeOnDelete();
            $table->string('external_id', 64);
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('currency', 8)->nullable();
            $table->string('payment_method')->nullable();
            $table->timestamp('paid_at')->nullable()->index();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['affiliate_store_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_payouts');
        Schema::dropIfExists('affiliate_visits');
        Schema::dropIfExists('affiliate_orders');
        Schema::dropIfExists('affiliate_stores');
        Schema::dropIfExists('affiliate_connections');
    }
};
