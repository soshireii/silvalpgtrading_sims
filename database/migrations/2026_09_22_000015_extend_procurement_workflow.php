<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('status')->default('draft')->change();
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('requested_by')->nullable()->after('ordered_by')->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('requested_by');
            $table->foreignId('approved_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->text('rejected_reason')->nullable()->after('approved_at');
            $table->timestamp('ordered_at')->nullable()->after('rejected_reason');
            $table->string('payment_terms')->nullable()->after('ordered_at');
            $table->timestamp('closed_at')->nullable()->after('payment_terms');
            $table->text('closed_reason')->nullable()->after('closed_at');
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->unsignedInteger('quantity_accepted')->default(0)->after('quantity_received');
            $table->unsignedInteger('quantity_rejected')->default(0)->after('quantity_accepted');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('goods_receipt_id')->nullable()->after('purchase_order_id');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->unsignedBigInteger('goods_receipt_id')->nullable()->after('purchase_order_id');
        });

        try {
            Schema::table('expenses', function (Blueprint $table) {
                $table->dropUnique(['purchase_order_id']);
            });
        } catch (Throwable) {
        }

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number')->unique();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at');
            $table->string('supplier_delivery_receipt_no')->nullable();
            $table->string('supplier_invoice_no')->nullable();
            $table->text('notes')->nullable();
            $table->text('discrepancy_flags')->nullable();
            $table->timestamps();
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity_delivered');
            $table->unsignedInteger('quantity_accepted');
            $table->unsignedInteger('quantity_rejected')->default(0);
            $table->text('reject_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::table('purchase_orders')->whereIn('status', ['ordered'])->update(['status' => 'ordered']);
        DB::table('purchase_orders')->whereIn('status', ['received'])->update(['status' => 'received']);
        DB::table('purchase_orders')->whereIn('status', ['cancelled'])->update(['status' => 'cancelled']);

        foreach (DB::table('purchase_orders')->get() as $po) {
            DB::table('purchase_orders')->where('id', $po->id)->update([
                'requested_by' => $po->requested_by ?? $po->ordered_by,
                'submitted_at' => $po->submitted_at ?? $po->order_date,
                'approved_by' => $po->approved_by ?? ($po->status === 'received' || $po->status === 'ordered' ? $po->ordered_by : null),
                'approved_at' => $po->approved_at ?? ($po->status === 'received' || $po->status === 'ordered' ? $po->order_date : null),
                'ordered_at' => $po->ordered_at ?? ($po->status === 'received' || $po->status === 'ordered' ? $po->order_date : null),
            ]);
        }

        $yearCounters = [];
        foreach (DB::table('purchase_orders')->orderBy('id')->get() as $po) {
            $year = substr((string) ($po->order_date ?: date('Y-m-d')), 0, 4);
            $yearCounters[$year] = ($yearCounters[$year] ?? 0) + 1;
            DB::table('purchase_orders')->where('id', $po->id)->update([
                'po_number' => 'PO-' . $year . '-' . str_pad((string) $yearCounters[$year], 4, '0', STR_PAD_LEFT),
            ]);
        }

        $receiptCounters = [];
        foreach (DB::table('purchase_orders')->where('status', 'received')->orderBy('id')->get() as $po) {
            $year = substr((string) ($po->received_at ?: $po->order_date ?: date('Y-m-d')), 0, 4);
            $receiptCounters[$year] = ($receiptCounters[$year] ?? 0) + 1;
            $receiptNumber = 'GRN-' . $year . '-' . str_pad((string) $receiptCounters[$year], 4, '0', STR_PAD_LEFT);
            $receivedBy = $po->received_by ?: $po->requested_by ?: $po->ordered_by;
            $receiptId = DB::table('goods_receipts')->insertGetId([
                'receipt_number' => $receiptNumber,
                'purchase_order_id' => $po->id,
                'received_by' => $receivedBy,
                'received_at' => $po->received_at ?: $po->order_date,
                'supplier_delivery_receipt_no' => null,
                'supplier_invoice_no' => null,
                'notes' => 'Backfill receipt for existing received purchase order.',
                'discrepancy_flags' => '[]',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach (DB::table('purchase_order_items')->where('purchase_order_id', $po->id)->get() as $item) {
                $accepted = (int) ($item->quantity_received ?: 0);
                DB::table('goods_receipt_items')->insert([
                    'goods_receipt_id' => $receiptId,
                    'purchase_order_item_id' => $item->id,
                    'quantity_delivered' => $accepted,
                    'quantity_accepted' => $accepted,
                    'quantity_rejected' => 0,
                    'reject_reason' => null,
                    'notes' => 'Backfilled from existing received quantity.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('purchase_order_items')->where('id', $item->id)->update([
                    'quantity_accepted' => $accepted,
                    'quantity_rejected' => 0,
                ]);
            }

            DB::table('purchase_order_events')->insert([
                'purchase_order_id' => $po->id,
                'user_id' => $receivedBy,
                'action' => 'received',
                'from_status' => 'ordered',
                'to_status' => 'received',
                'note' => 'Backfilled receipt ' . $receiptNumber,
                'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_events');
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn('goods_receipt_id');
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn('goods_receipt_id');
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn(['quantity_accepted', 'quantity_rejected']);
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('requested_by');
            $table->dropColumn([
                'submitted_at', 'approved_at', 'rejected_reason', 'ordered_at',
                'payment_terms', 'closed_at', 'closed_reason',
            ]);
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->enum('status', ['ordered', 'received', 'cancelled'])->default('ordered')->change();
        });
    }
};
