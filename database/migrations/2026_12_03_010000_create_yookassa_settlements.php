<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('yookassa_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('yookassa_payment_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id')->unique();
            $table->string('receipt_id')->nullable()->unique();
            $table->string('status', 16)->index();
            $table->json('quantities');
            $table->timestamp('first_attempt_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('yookassa_settlements');
    }
};
