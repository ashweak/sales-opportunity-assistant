<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Survives account deletion so a restore re-applies it (plan §11).
        Schema::create('deletion_markers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->timestamp('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deletion_markers');
    }
};
