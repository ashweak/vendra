<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Plans (Libre, Starter, Pro), owner payment submissions, and platform billing settings. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('name', 60);
            $table->string('tagline', 160)->nullable();
            $table->unsignedInteger('price_monthly_cents')->default(0);
            $table->unsignedInteger('price_yearly_cents')->default(0);
            $table->unsignedInteger('staff_limit');
            $table->unsignedInteger('ai_monthly_limit');
            $table->unsignedInteger('module_limit')->nullable(); // null = every module
            $table->json('features')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::table('plans')->insert([
            ['key' => 'libre', 'name' => 'Libre', 'tagline' => 'Free forever for one-person shops', 'price_monthly_cents' => 0, 'price_yearly_cents' => 0,
                'staff_limit' => 0, 'ai_monthly_limit' => 100, 'module_limit' => 1, 'features' => json_encode([]), 'sort' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'starter', 'name' => 'Starter', 'tagline' => 'For small teams', 'price_monthly_cents' => 29900, 'price_yearly_cents' => 299000,
                'staff_limit' => 3, 'ai_monthly_limit' => 500, 'module_limit' => null,
                'features' => json_encode(['custom_look', 'gallery', 'reports', 'csv_import', 'hide_badge']), 'sort' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'pro', 'name' => 'Pro', 'tagline' => 'Everything, for growing businesses', 'price_monthly_cents' => 69900, 'price_yearly_cents' => 699000,
                'staff_limit' => 10, 'ai_monthly_limit' => 2000, 'module_limit' => null,
                'features' => json_encode(['custom_look', 'gallery', 'reports', 'csv_import', 'hide_badge', 'messenger']), 'sort' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('billing_cycle', 10)->default('monthly'); // monthly | yearly
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->date('reminded_for')->nullable(); // the end date the last reminder was about (one reminder each)
        });
        // Businesses created before plans existed keep full access on Pro (trial ones get 30 days from now).
        $pro = DB::table('plans')->where('key', 'pro')->value('id');
        DB::table('subscriptions')->whereNull('plan_id')->update(['plan_id' => $pro, 'plan_name' => 'Pro', 'monthly_fee_cents' => 69900, 'staff_limit' => 10, 'ai_monthly_limit' => 2000]);
        DB::table('subscriptions')->where('status', 'trial')->update(['trial_ends_at' => $now->copy()->addDays(30)]);

        Schema::create('payment_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('billing_cycle', 10);
            $table->unsignedInteger('amount_cents');
            $table->string('reference', 120);
            $table->string('proof_mime', 40)->nullable();
            $table->longText('proof_data')->nullable(); // re-encoded screenshot, base64 (kept in the database so it survives restarts)
            $table->string('status', 12)->default('pending'); // pending | approved | rejected
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('control_admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('payment_submissions');
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn(['billing_cycle', 'trial_ends_at', 'grace_ends_at', 'reminded_for']);
        });
        Schema::dropIfExists('plans');
    }
};
