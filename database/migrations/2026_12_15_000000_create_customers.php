<?php

use App\Support\CustomerPhone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['callback_requests', 'orders', 'rental_requests'];

    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 16)->unique();
            $table->timestamps();
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
                $table->index(['customer_id', 'created_at']);
                if ($name === 'callback_requests') {
                    $table->uuid('callback_token')->nullable()->unique();
                }
            });
        }

        foreach (self::TABLES as $name) {
            DB::table($name)->select('id', 'phone')
                ->when($name === 'callback_requests', fn ($query) => $query->whereNull('anonymized_at'))
                ->chunkById(500, function ($records) use ($name) {
                    $phones = $records->mapWithKeys(fn ($row) => [$row->id => CustomerPhone::normalize($row->phone ?? '')])->filter();
                    if ($phones->isEmpty()) {
                        return;
                    }

                    DB::transaction(function () use ($phones, $name) {
                        $now = now();
                        $contacts = $phones->unique()->map(fn ($phone) => ['phone' => $phone, 'created_at' => $now, 'updated_at' => $now]);
                        DB::table('customers')->upsert($contacts->values()->all(), ['phone'], ['phone']);
                        $ids = DB::table('customers')->whereIn('phone', $phones->values())->pluck('id', 'phone');
                        foreach ($phones as $id => $phone) {
                            DB::table($name)->where('id', $id)->update(['customer_id' => $ids[$phone]]);
                        }
                    });
                });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropForeign(['customer_id']);
                $table->dropIndex(['customer_id', 'created_at']);
                $table->dropColumn('customer_id');
                if ($name === 'callback_requests') {
                    $table->dropUnique(['callback_token']);
                    $table->dropColumn('callback_token');
                }
            });
        }
        Schema::dropIfExists('customers');
    }
};
