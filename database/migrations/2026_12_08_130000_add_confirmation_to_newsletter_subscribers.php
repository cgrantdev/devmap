<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email signups get double opt-in and unsubscribe (Colin, Dec 8 2026).
 * New nullable columns only, plus wants_weekly (default on).
 *
 * - confirm_token / confirmation_sent_at / confirmed_at: the "confirm
 *   your email" step. Nobody gets marketing email until confirmed_at is
 *   set, so rows from before this change get nothing until they confirm.
 * - unsubscribe_token / unsubscribed_at: the link in every email.
 * - wants_weekly: the weekly deals email. Off for people who only asked
 *   for a price alert.
 * - last_weekly_sent_at: so a rerun never sends the same week twice.
 * - signup_ip / signup_path: record of where the signup came from.
 *
 * Every step checks first, so a partly applied run can be run again.
 */
return new class extends Migration
{
    private const TABLE = 'newsletter_subscribers';

    public function up(): void
    {
        $this->addColumn('wants_weekly', fn (Blueprint $t) => $t->boolean('wants_weekly')->default(true));
        $this->addColumn('confirm_token', fn (Blueprint $t) => $t->string('confirm_token', 64)->nullable());
        $this->addColumn('confirmation_sent_at', fn (Blueprint $t) => $t->timestamp('confirmation_sent_at')->nullable());
        $this->addColumn('confirmed_at', fn (Blueprint $t) => $t->timestamp('confirmed_at')->nullable());
        $this->addColumn('unsubscribe_token', fn (Blueprint $t) => $t->string('unsubscribe_token', 64)->nullable());
        $this->addColumn('unsubscribed_at', fn (Blueprint $t) => $t->timestamp('unsubscribed_at')->nullable());
        $this->addColumn('last_weekly_sent_at', fn (Blueprint $t) => $t->timestamp('last_weekly_sent_at')->nullable());
        $this->addColumn('signup_ip', fn (Blueprint $t) => $t->string('signup_ip', 45)->nullable());
        $this->addColumn('signup_path', fn (Blueprint $t) => $t->string('signup_path', 191)->nullable());

        if (Schema::hasColumn(self::TABLE, 'confirm_token') && ! Schema::hasIndex(self::TABLE, ['confirm_token'], 'unique')) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->unique('confirm_token'));
        }
        if (Schema::hasColumn(self::TABLE, 'unsubscribe_token') && ! Schema::hasIndex(self::TABLE, ['unsubscribe_token'], 'unique')) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->unique('unsubscribe_token'));
        }
        if (Schema::hasColumn(self::TABLE, 'confirmed_at') && ! Schema::hasIndex(self::TABLE, ['confirmed_at'])) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->index('confirmed_at'));
        }
    }

    public function down(): void
    {
        // Indexes first: SQLite cannot drop a column an index still uses.
        if (Schema::hasIndex(self::TABLE, ['confirm_token'], 'unique')) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->dropUnique(['confirm_token']));
        }
        if (Schema::hasIndex(self::TABLE, ['unsubscribe_token'], 'unique')) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->dropUnique(['unsubscribe_token']));
        }
        if (Schema::hasIndex(self::TABLE, ['confirmed_at'])) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->dropIndex(['confirmed_at']));
        }

        $columns = [
            'signup_path', 'signup_ip', 'last_weekly_sent_at', 'unsubscribed_at',
            'unsubscribe_token', 'confirmed_at', 'confirmation_sent_at', 'confirm_token', 'wants_weekly',
        ];
        foreach ($columns as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }

    private function addColumn(string $column, Closure $definition): void
    {
        if (! Schema::hasColumn(self::TABLE, $column)) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $definition($t));
        }
    }
};
