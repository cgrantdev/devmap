<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor submissions for the coupon page (agency spec, Dec 2026; Colin,
 * Dec 4: vendors submit, Julia approves). Vendors post sales, upload COAs
 * and give their city and region from the vendor dashboard. Nothing shows
 * until Julia approves it in /admin/vendor-submissions.
 *
 * - vendor_promotions and vendor_coas get a review state. Existing rows
 *   and anything an admin adds are approved; vendor rows start pending.
 * - vendor_coas.file_path holds a PDF; image_path becomes the thumbnail,
 *   which a PDF may not have.
 * - vendor_settings.city and region, set by an admin or by an approved
 *   vendor_profile_changes row.
 *
 * Every step checks first, so a partly applied run can be run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['vendor_promotions', 'vendor_coas'] as $table) {
            $this->addColumn($table, 'status', fn (Blueprint $t) => $t->string('status', 16)->default('approved'));
            $this->addColumn($table, 'submitted_by_user_id', fn (Blueprint $t) => $t->unsignedBigInteger('submitted_by_user_id')->nullable());
            $this->addColumn($table, 'reviewed_by_user_id', fn (Blueprint $t) => $t->unsignedBigInteger('reviewed_by_user_id')->nullable());
            $this->addColumn($table, 'reviewed_at', fn (Blueprint $t) => $t->timestamp('reviewed_at')->nullable());
            $this->addColumn($table, 'review_note', fn (Blueprint $t) => $t->string('review_note', 500)->nullable());
        }

        // Path on the public disk, vendor-coas/{brand_id}/{file}.pdf.
        $this->addColumn('vendor_coas', 'file_path', fn (Blueprint $t) => $t->string('file_path', 255)->nullable());
        Schema::table('vendor_coas', function (Blueprint $table) {
            $table->string('image_path', 255)->nullable()->change();
        });

        $this->addColumn('vendor_settings', 'city', fn (Blueprint $t) => $t->string('city', 80)->nullable());
        $this->addColumn('vendor_settings', 'region', fn (Blueprint $t) => $t->string('region', 80)->nullable());

        if (! Schema::hasTable('vendor_profile_changes')) {
            Schema::create('vendor_profile_changes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('brand_id')->constrained('brands')->cascadeOnDelete();
                // The values the vendor asked for, e.g. {"city": "Austin", "region": "Texas"}.
                $table->json('changes');
                $table->string('status', 16)->default('pending');
                $table->unsignedBigInteger('submitted_by_user_id')->nullable();
                $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('review_note', 500)->nullable();
                $table->timestamps();

                $table->index(['brand_id', 'status']);
                $table->index(['status', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_profile_changes');

        foreach (['vendor_settings' => ['city', 'region'], 'vendor_coas' => ['file_path']] as $table => $columns) {
            foreach ($columns as $column) {
                $this->dropColumn($table, $column);
            }
        }
        foreach (['vendor_promotions', 'vendor_coas'] as $table) {
            foreach (['status', 'submitted_by_user_id', 'reviewed_by_user_id', 'reviewed_at', 'review_note'] as $column) {
                $this->dropColumn($table, $column);
            }
        }
    }

    private function addColumn(string $table, string $column, Closure $definition): void
    {
        if (! Schema::hasColumn($table, $column)) {
            Schema::table($table, fn (Blueprint $t) => $definition($t));
        }
    }

    private function dropColumn(string $table, string $column): void
    {
        if (Schema::hasColumn($table, $column)) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
        }
    }
};
