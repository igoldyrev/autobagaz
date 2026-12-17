<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('callback_requests', function (Blueprint $table) {
            $table->string('request_type', 32)->default('callback');
            $table->string('source', 32)->nullable();
            $table->foreignId('vehicle_configuration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('vehicle_make')->nullable();
            $table->string('vehicle_model')->nullable();
            $table->unsignedSmallInteger('vehicle_year')->nullable();
            $table->text('vehicle_details')->nullable();
            $table->string('equipment_type', 32)->nullable();
            $table->text('comment')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('callback_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehicle_configuration_id');
            $table->dropColumn(['request_type', 'source', 'vehicle_make', 'vehicle_model', 'vehicle_year', 'vehicle_details', 'equipment_type', 'comment']);
        });
    }
};
