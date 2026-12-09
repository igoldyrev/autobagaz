<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PREVIOUS_CONTENT = 'Способ оплаты согласуется при подтверждении заказа. Доступные варианты зависят от способа получения товара. Перед оплатой менеджер подтвердит наличие, итоговую стоимость и условия получения.';

    private const CONTENT = 'Товары можно оплатить онлайн сразу после оформления заказа. Кнопка оплаты появится в карточке заказа.';

    public function up(): void
    {
        DB::table('product_page_information')->where('payment_content', self::PREVIOUS_CONTENT)
            ->update(['payment_content' => self::CONTENT, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('product_page_information')->where('payment_content', self::CONTENT)
            ->update(['payment_content' => self::PREVIOUS_CONTENT, 'updated_at' => now()]);
    }
};
