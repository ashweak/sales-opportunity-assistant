<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunity_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('candidate_key'); // e.g. "3x1|7x1"
            $table->string('reason');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('until');
            $table->timestamps();
            $table->index(['business_id', 'candidate_key']);
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 64)->unique(); // unguessable public link id
            $table->string('title');
            $table->string('status')->default('draft'); // draft | published | paused | ended | archived
            $table->string('pause_reason')->nullable();
            // Working (draft) fields — public page only ever shows the current immutable version
            $table->unsignedBigInteger('price')->default(0);
            $table->timestamp('starts_at')->nullable(); // UTC
            $table->timestamp('ends_at')->nullable();   // UTC
            $table->unsignedInteger('unit_cap')->default(10);
            $table->text('caption')->nullable();
            $table->text('pickup_note')->nullable();
            $table->string('opportunity_reason')->nullable();
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'id']);
            $table->index(['business_id', 'status']);
        });

        Schema::create('offer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('offer_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['offer_id', 'product_id']);
            $table->foreign(['business_id', 'offer_id'])->references(['business_id', 'id'])->on('offers')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
        });

        Schema::create('offer_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('offer_id');
            $table->unsignedInteger('version');
            $table->string('title');
            $table->unsignedBigInteger('price');        // P
            $table->unsignedBigInteger('list_total');   // sum of regular prices
            $table->unsignedBigInteger('cost_total');   // C (private)
            $table->unsignedBigInteger('fixed_cost');   // F (private)
            $table->unsignedInteger('fee_bps');         // r
            $table->unsignedInteger('margin_floor_bps');
            $table->unsignedBigInteger('min_price');
            $table->bigInteger('contribution');
            $table->json('items'); // [{product_id, sku, name, quantity, unit_price, unit_cost}]
            $table->text('caption')->nullable();
            $table->text('pickup_note')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedInteger('unit_cap');
            $table->foreignId('approved_by')->constrained('users');
            $table->timestamp('approved_at');
            $table->timestamps();
            $table->unique(['offer_id', 'version']);
            $table->foreign(['business_id', 'offer_id'])->references(['business_id', 'id'])->on('offers')->cascadeOnDelete();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('offer_id');
            $table->foreignId('offer_version_id')->constrained('offer_versions');
            $table->string('reference', 20);
            $table->string('submission_key', 64);
            $table->string('access_token_hash', 64)->unique();
            $table->string('customer_name');
            $table->string('customer_contact');
            $table->boolean('promo_consent')->default(false);
            $table->string('source')->default('direct'); // facebook | qr | direct | other
            $table->unsignedInteger('quantity');         // bundles
            $table->unsignedBigInteger('unit_price');    // snapshot
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('cost_total');    // snapshot for all bundles
            $table->unsignedBigInteger('fixed_cost_total');
            $table->unsignedInteger('fee_bps');
            $table->string('status')->default('pending');
            $table->string('payment_status')->default('unpaid');
            $table->unsignedBigInteger('amount_paid')->default(0);
            $table->unsignedBigInteger('amount_refunded')->default(0);
            $table->timestamp('pending_expires_at')->nullable();
            $table->timestamp('pickup_deadline')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('closed_at')->nullable(); // declined/cancelled/expired
            $table->string('close_reason')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'submission_key']);
            $table->unique(['business_id', 'reference']);
            $table->unique(['business_id', 'id']);
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'offer_id', 'created_at']);
            $table->foreign(['business_id', 'offer_id'])->references(['business_id', 'id'])->on('offers');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->string('sku', 64);
            $table->string('name');
            $table->unsignedInteger('per_bundle');
            $table->unsignedInteger('quantity'); // per_bundle × bundles
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('unit_cost');
            $table->unsignedInteger('restocked')->default(0);
            $table->foreign(['business_id', 'order_id'])->references(['business_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])->references(['business_id', 'id'])->on('products');
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('quantity');
            $table->string('status')->default('active'); // active | released | consumed
            $table->timestamps();
            $table->index(['business_id', 'product_id', 'status']);
            $table->foreign(['business_id', 'order_id'])->references(['business_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])->references(['business_id', 'id'])->on('products');
        });

        Schema::create('order_status_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->foreign(['business_id', 'order_id'])->references(['business_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        Schema::create('payment_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->string('kind'); // payment | refund
            $table->unsignedBigInteger('amount');
            $table->string('method')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->foreign(['business_id', 'order_id'])->references(['business_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('refund_amount')->default(0);
            $table->unsignedBigInteger('non_recoverable_cost')->default(0);
            $table->string('note');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->foreign(['business_id', 'order_id'])->references(['business_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained('returns')->cascadeOnDelete();
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedInteger('quantity_returned');
            $table->unsignedInteger('quantity_restocked');
        });

        Schema::create('campaign_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('offer_id');
            $table->string('type');   // view | submit
            $table->string('source')->default('direct');
            $table->string('visitor_hash', 64)->nullable(); // per-session hash, no identity
            $table->timestamp('created_at')->useCurrent();
            $table->index(['business_id', 'offer_id', 'type']);
        });

        Schema::create('caption_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('offer_id');
            $table->string('fingerprint', 64);
            $table->string('language', 10);
            $table->string('provider');
            $table->text('text');
            $table->timestamps();
            $table->unique(['business_id', 'offer_id', 'fingerprint', 'language']);
        });

        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind');
            $table->string('provider');
            $table->string('outcome'); // ok | rejected | error | fallback | limited
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['ai_usage', 'caption_drafts', 'campaign_events', 'return_items', 'returns', 'payment_records', 'order_status_events', 'reservations', 'order_items', 'orders', 'offer_versions', 'offer_items', 'offers', 'opportunity_dismissals'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
