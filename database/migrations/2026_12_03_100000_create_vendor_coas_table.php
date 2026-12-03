<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COA screenshots a vendor sends us, shown on its /coupon/{slug} page
 * (agency coupon-page mockup, Dec 2026). Julia uploads them from the
 * vendor's admin page. These are public images, unlike the private
 * documents behind vendor_certification_claims.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_coas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained('brands')->cascadeOnDelete();
            // What the COA covers, e.g. "BPC-157 10mg".
            $table->string('compound', 120);
            $table->string('lab', 120)->nullable();
            // Free text as printed on the COA, e.g. "99.4%".
            $table->string('purity', 40)->nullable();
            $table->date('tested_on')->nullable();
            // Path on the public disk: vendor-coas/{brand_id}/{file}.
            $table->string('image_path', 255);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['brand_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_coas');
    }
};
