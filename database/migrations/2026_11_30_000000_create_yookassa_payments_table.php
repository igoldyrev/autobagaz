<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('yookassa_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_terms_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('shop_id', 32);
            $table->uuid('request_id')->unique();
            $table->uuid('payment_id')->nullable()->unique();
            $table->decimal('amount', 12, 2);
            $table->string('return_url', 512);
            $table->string('status', 16);
            $table->timestamps();
            $table->index(['shop_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('yookassa_payments');
    }
};
