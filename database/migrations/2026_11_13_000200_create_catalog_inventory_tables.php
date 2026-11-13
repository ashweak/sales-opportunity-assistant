<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 64);
            $table->string('name');
            $table->string('category')->nullable();
            $table->unsignedBigInteger('price');            // centavos
            $table->unsignedBigInteger('cost')->nullable();  // centavos; null = missing
            $table->timestamp('cost_updated_at')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedTinyInteger('priority')->default(0); // owner priority 0-3
            $table->string('image_path')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'sku']);
            $table->unique(['business_id', 'id']); // target for composite FKs
            $table->index(['business_id', 'category']);
        });

        Schema::create('compatible_pairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('product_a_id');
            $table->unsignedBigInteger('product_b_id');
            $table->timestamps();
            $table->unique(['business_id', 'product_a_id', 'product_b_id']);
            $table->foreign(['business_id', 'product_a_id'])->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_b_id'])->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
        });

        Schema::create('category_pairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('category_a');
            $table->string('category_b');
            $table->timestamps();
            $table->unique(['business_id', 'category_a', 'category_b']);
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('on_hand')->default(0);
            $table->unsignedInteger('reserved')->default(0);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'product_id']);
            $table->foreign(['business_id', 'product_id'])->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->string('type'); // opening | receipt | external_sale | correction | fulfillment | return
            $table->integer('quantity'); // signed change to on-hand
            $table->unsignedInteger('balance_after');
            $table->string('reason')->nullable();
            $table->foreignId('corrects_movement_id')->nullable()->constrained('stock_movements');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->foreign(['business_id', 'product_id'])->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
            $table->index(['business_id', 'product_id', 'created_at']);
            $table->index(['business_id', 'type', 'created_at']);
        });

        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('filename');
            $table->string('status')->default('previewed'); // previewed | confirmed | discarded
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_valid')->default(0);
            $table->json('rows');
            $table->json('errors');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['imports', 'stock_movements', 'stock_balances', 'category_pairs', 'compatible_pairs', 'products'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
