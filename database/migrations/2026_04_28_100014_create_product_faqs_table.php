<?php
// 2026_04_28_100014_create_product_faqs_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_faqs', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // S'attache à un 'simple' OU à un 'package' (jamais à un 'item')
            $table->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();

            $table->string('question');
            $table->text('answer');

            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['product_id', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_faqs');
    }
};
