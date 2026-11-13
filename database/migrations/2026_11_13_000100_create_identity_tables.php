<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_platform_admin')->default(false);
            $table->text('mfa_secret')->nullable();          // encrypted cast
            $table->timestamp('mfa_enabled_at')->nullable();
            $table->unsignedBigInteger('current_business_id')->nullable();
        });

        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('timezone')->default('Asia/Manila');
            $table->string('currency', 3)->default('PHP');
            $table->string('plan')->default('starter');
            $table->string('mode')->default('test');          // test | live
            $table->string('status')->default('active');      // active | closing
            $table->timestamp('closure_requested_at')->nullable();
            $table->boolean('accepting_orders')->default(true); // public submission pause switch
            // Pricing policy (basis points; 10000 = 100%)
            $table->unsignedInteger('margin_floor_bps')->default(2000);
            $table->unsignedInteger('payment_fee_bps')->default(0);
            $table->unsignedBigInteger('packaging_cost')->default(0); // centavos per bundle (F)
            $table->unsignedInteger('default_discount_bps')->default(1000);
            // Pickup policy
            $table->string('pickup_address')->nullable();
            $table->text('pickup_instructions')->nullable();
            $table->unsignedInteger('pending_hours')->default(24);
            $table->unsignedInteger('pickup_days')->default(3);
            // Data rules
            $table->unsignedInteger('stock_freshness_hours')->default(24);
            $table->unsignedInteger('cost_review_days')->default(90);
            $table->unsignedInteger('slow_window_days')->default(30);
            $table->unsignedInteger('slow_max_units')->default(2);
            $table->date('sales_capture_started_on')->nullable(); // all external sales recorded since
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role'); // owner | manager | staff
            $table->timestamps();
            $table->unique(['business_id', 'user_id']);
        });

        Schema::create('support_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('granted_by')->constrained('users');
            $table->string('reason');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('support_grants');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('businesses');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_platform_admin', 'mfa_secret', 'mfa_enabled_at', 'current_business_id']));
    }
};
