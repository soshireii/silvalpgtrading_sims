<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $expensePurchaseFk = DB::selectOne(
            "SELECT COUNT(*) AS aggregate FROM information_schema.table_constraints
             WHERE constraint_schema = DATABASE()
               AND table_name = 'expenses'
               AND constraint_name = 'expenses_purchase_order_id_foreign'"
        );
        if ((int) ($expensePurchaseFk->aggregate ?? 0) > 0) {
            DB::statement('ALTER TABLE expenses DROP FOREIGN KEY expenses_purchase_order_id_foreign');
        }

        $expenseUnique = DB::selectOne(
            "SELECT COUNT(*) AS aggregate FROM information_schema.statistics
             WHERE table_schema = DATABASE()
               AND table_name = 'expenses'
               AND index_name = 'expenses_purchase_order_id_unique'"
        );
        if ((int) ($expenseUnique->aggregate ?? 0) > 0) {
            DB::statement('ALTER TABLE expenses DROP INDEX expenses_purchase_order_id_unique');
        }

        $expenseReceiptFk = DB::selectOne(
            "SELECT COUNT(*) AS aggregate FROM information_schema.table_constraints
             WHERE constraint_schema = DATABASE()
               AND table_name = 'expenses'
               AND constraint_name = 'expenses_goods_receipt_id_foreign'"
        );
        if ((int) ($expenseReceiptFk->aggregate ?? 0) === 0) {
            DB::statement(
                'ALTER TABLE expenses ADD CONSTRAINT expenses_goods_receipt_id_foreign
                 FOREIGN KEY (goods_receipt_id) REFERENCES goods_receipts(id) ON DELETE SET NULL'
            );
        }

        $stockReceiptFk = DB::selectOne(
            "SELECT COUNT(*) AS aggregate FROM information_schema.table_constraints
             WHERE constraint_schema = DATABASE()
               AND table_name = 'stock_movements'
               AND constraint_name = 'stock_movements_goods_receipt_id_foreign'"
        );
        if ((int) ($stockReceiptFk->aggregate ?? 0) === 0) {
            DB::statement(
                'ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_goods_receipt_id_foreign
                 FOREIGN KEY (goods_receipt_id) REFERENCES goods_receipts(id) ON DELETE SET NULL'
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE stock_movements DROP FOREIGN KEY stock_movements_goods_receipt_id_foreign');
        DB::statement('ALTER TABLE expenses DROP FOREIGN KEY expenses_goods_receipt_id_foreign');
    }
};
