<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vendra Control: its own admin accounts, passkeys, sessions, tamper-evident log and delayed actions. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('control_admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('role'); // super | support | billing | auditor
            $table->string('webauthn_handle', 64)->unique(); // random, not the id, so it reveals nothing
            $table->boolean('is_demo')->default(false);
            $table->timestamp('active_at')->nullable(); // null until a pending "add admin" has run
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('control_passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('control_admin_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('credential_id', 512)->unique(); // base64url
            $table->text('public_key'); // PEM
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('control_enrolments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('control_admin_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('control_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('control_admin_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash', 64)->unique();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('control_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('control_admin_id')->constrained()->cascadeOnDelete();
            $table->foreignId('control_recovery_code_id')->constrained()->cascadeOnDelete();
            $table->timestamp('ready_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('control_sessions', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->foreignId('control_admin_id')->constrained()->cascadeOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamp('stepped_up_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('ended_reason', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('control_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('control_admin_id')->nullable(); // no FK: the log outlives admins
            $table->string('admin_name')->nullable();
            $table->string('action', 80);
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('prev_hash', 64);
            $table->string('hash', 64);
            $table->timestamp('created_at');
            $table->index('created_at');
        });

        Schema::create('control_pending_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('control_admin_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('payload')->nullable();
            $table->string('summary');
            $table->timestamp('run_at');
            $table->timestamp('ran_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->string('result')->nullable();
            $table->timestamps();
            $table->index(['ran_at', 'cancelled_at', 'run_at']);
        });

        Schema::create('control_probes', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 45);
            $table->string('path', 255);
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at');
            $table->index(['ip', 'created_at']);
        });

        Schema::create('control_sign_in_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('control_admin_id')->nullable();
            $table->string('ip', 45);
            $table->boolean('succeeded');
            $table->string('reason', 60)->nullable();
            $table->timestamp('created_at');
            $table->index(['control_admin_id', 'created_at']);
        });

        Schema::create('control_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('control_admin_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        // Support grants now name a Control admin; payments record which Control admin verified them.
        Schema::table('support_grants', function (Blueprint $table) {
            $table->foreignId('control_admin_id')->nullable()->constrained()->cascadeOnDelete();
        });
        Schema::table('support_grants', function (Blueprint $table) {
            $table->unsignedBigInteger('admin_user_id')->nullable()->change();
        });
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->foreignId('control_admin_id')->nullable()->constrained()->nullOnDelete();
        });
        // Control can lock a Vendra account (owner or staff).
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('locked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('locked_at'));
        Schema::table('subscription_payments', fn (Blueprint $t) => $t->dropConstrainedForeignId('control_admin_id'));
        Schema::table('support_grants', fn (Blueprint $t) => $t->dropConstrainedForeignId('control_admin_id'));
        foreach (['control_notes', 'control_sign_in_attempts', 'control_probes', 'control_pending_actions', 'control_audit_logs',
            'control_sessions', 'control_recoveries', 'control_recovery_codes', 'control_enrolments', 'control_passkeys', 'control_admins'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
