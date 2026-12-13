<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderEvent;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderService
{
    public const EXPENSE_CATEGORY = 'Supplier Restock';

    public function __construct(protected StockService $stock) {}

    public function create(int $supplierId, array $items, int $userId, ?string $expectedDate = null, ?string $notes = null, ?string $paymentTerms = null): PurchaseOrder
    {
        $supplier = Supplier::whereKey($supplierId)->where('is_active', true)->first();
        if (! $supplier) {
            throw ValidationException::withMessages(['supplier_id' => 'Only active suppliers can be used for purchase orders.']);
        }

        $productIds = array_column($items, 'product_id');
        if (count($productIds) !== count(array_unique($productIds))) {
            throw ValidationException::withMessages(['items' => 'Each gas product can only appear once on a stock-in order.']);
        }

        $warnings = [];
        foreach ($items as $item) {
            $product = Product::find($item['product_id']);
            if (! $product) {
                throw ValidationException::withMessages(['items' => 'A selected product no longer exists.']);
            }
            $quantity = (int) ($item['quantity'] ?? 0);
            $unitCost = (float) ($item['unit_cost'] ?? -1);
            if ($quantity < 1) {
                throw ValidationException::withMessages(['items' => 'Every line quantity must be at least 1.']);
            }
            if ($unitCost < 0) {
                throw ValidationException::withMessages(['items' => 'Every unit cost must be 0 or more.']);
            }
            $costPrice = (float) ($product->cost_price ?? 0);
            if ($costPrice > 0) {
                $difference = abs($unitCost - $costPrice) / $costPrice * 100;
                if ($difference > 10) {
                    $warnings[] = "{$product->name} unit cost differs from cost price by " . number_format($difference, 2) . '%';
                }
            }
        }

        return DB::transaction(function () use ($supplier, $items, $userId, $expectedDate, $notes, $paymentTerms, $warnings) {
            $po = PurchaseOrder::create([
                'po_number' => $this->newNumber(),
                'supplier_id' => $supplier->id,
                'status' => 'draft',
                'order_date' => now()->toDateString(),
                'expected_date' => $expectedDate,
                'requested_by' => $userId,
                'ordered_by' => null,
                'payment_terms' => $paymentTerms,
                'notes' => $notes,
            ]);

            foreach ($items as $item) {
                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'product_id' => $item['product_id'],
                    'quantity_ordered' => (int) $item['quantity'],
                    'quantity_received' => 0,
                    'quantity_accepted' => 0,
                    'quantity_rejected' => 0,
                    'unit_cost' => (float) $item['unit_cost'],
                ]);
            }

            $this->event($po, $userId, 'created', null, 'draft', $warnings ? implode('; ', $warnings) : null);

            return $po->load('items.product', 'supplier');
        });
    }

    public function submit(PurchaseOrder $purchaseOrder, int $userId): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $userId) {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            if ($po->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only draft requests can be submitted for approval.']);
            }
            if ($po->requested_by && $po->requested_by !== $userId) {
                throw ValidationException::withMessages(['status' => 'Only the requester can submit this purchase request.']);
            }
            $from = $po->status;
            $po->update(['status' => 'pending_approval', 'submitted_at' => now()]);
            $this->event($po, $userId, 'submitted', $from, 'pending_approval');
            return $po->fresh();
        });
    }

    public function approve(PurchaseOrder $purchaseOrder, int $adminUserId): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $adminUserId) {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            $admin = User::find($adminUserId);
            if (! $admin || $admin->role !== 'admin') {
                throw ValidationException::withMessages(['status' => 'Only an admin can approve this request.']);
            }
            if ($po->status !== 'pending_approval') {
                throw ValidationException::withMessages(['status' => 'Only requests waiting for approval can be approved.']);
            }
            $from = $po->status;
            $po->update([
                'status' => 'approved',
                'approved_by' => $adminUserId,
                'approved_at' => now(),
                'rejected_reason' => null,
            ]);
            $this->event($po, $adminUserId, 'approved', $from, 'approved');
            return $po->fresh();
        });
    }

    public function reject(PurchaseOrder $purchaseOrder, int $adminUserId, string $reason): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $adminUserId, $reason) {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            $admin = User::find($adminUserId);
            if (! $admin || $admin->role !== 'admin') {
                throw ValidationException::withMessages(['status' => 'Only an admin can reject this request.']);
            }
            if ($po->status !== 'pending_approval') {
                throw ValidationException::withMessages(['status' => 'Only requests waiting for approval can be rejected.']);
            }
            if (trim($reason) === '') {
                throw ValidationException::withMessages(['rejected_reason' => 'A rejection reason is required.']);
            }
            $from = $po->status;
            $po->update(['status' => 'rejected', 'rejected_reason' => trim($reason)]);
            $this->event($po, $adminUserId, 'rejected', $from, 'rejected', trim($reason));
            return $po->fresh();
        });
    }

    public function markOrdered(PurchaseOrder $purchaseOrder, int $adminUserId): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $adminUserId) {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            $admin = User::find($adminUserId);
            if (! $admin || $admin->role !== 'admin') {
                throw ValidationException::withMessages(['status' => 'Only an admin can mark this PO as ordered.']);
            }
            if ($po->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'Only approved purchase orders can be sent to the supplier.']);
            }
            $from = $po->status;
            $po->update([
                'status' => 'ordered',
                'ordered_at' => now(),
                'ordered_by' => $adminUserId,
            ]);
            $this->event($po, $adminUserId, 'ordered', $from, 'ordered');
            return $po->fresh();
        });
    }

    /**
     * $lines = [
     *  item_id => ['delivered'=>, 'accepted'=>, 'rejected'=>, 'reject_reason'=>, 'notes'=>]
     * ]
     */
    public function receive(
        PurchaseOrder $purchaseOrder,
        array $lines,
        int $userId,
        string $deliveryReceiptNo = 'LEGACY-DR',
        ?string $invoiceNo = null,
        ?string $notes = null,
        bool $updateCostPrices = false,
        ?string $overReceiptReason = null,
    ): PurchaseOrder {
        return DB::transaction(function () use ($purchaseOrder, $lines, $userId, $deliveryReceiptNo, $invoiceNo, $notes, $updateCostPrices, $overReceiptReason) {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            if (! in_array($po->status, ['ordered', 'partially_received'], true)) {
                throw ValidationException::withMessages(['status' => 'Only ordered or partially received purchase orders can receive goods.']);
            }
            if (trim($deliveryReceiptNo) === '') {
                throw ValidationException::withMessages(['supplier_delivery_receipt_no' => 'Supplier delivery receipt number is required.']);
            }

            $po->load('items.product', 'supplier');
            $discrepancies = [];
            $totalAcceptedCost = 0.0;
            $receiptLines = [];
            $anything = false;

            foreach ($po->items as $item) {
                $line = $lines[$item->id] ?? null;
                if (is_numeric($line)) {
                    $line = ['delivered' => (int) $line, 'accepted' => (int) $line, 'rejected' => 0];
                }
                if (! $line) {
                    continue;
                }
                $delivered = max(0, (int) ($line['delivered'] ?? 0));
                $accepted = max(0, (int) ($line['accepted'] ?? 0));
                $rejected = max(0, (int) ($line['rejected'] ?? 0));
                if ($accepted + $rejected !== $delivered) {
                    throw ValidationException::withMessages(["line_{$item->id}" => "{$item->product->name}: accepted + rejected must equal delivered."]);
                }
                if ($delivered > 0) {
                    $anything = true;
                }
                if ($rejected > 0 && trim((string) ($line['reject_reason'] ?? '')) === '') {
                    throw ValidationException::withMessages(["reject_reason_{$item->id}" => "A reject reason is required for {$item->product->name}."]);
                }

                $remaining = $item->remaining_quantity;
                $cumulativeAccepted = (int) $item->accepted_quantity + $accepted;
                if ($cumulativeAccepted > (int) $item->quantity_ordered) {
                    $user = User::find($userId);
                    if (! $user || $user->role !== 'admin' || trim((string) $overReceiptReason) === '') {
                        throw ValidationException::withMessages([
                            "line_{$item->id}" => "{$item->product->name}: accepted quantity exceeds the remaining ordered quantity ({$remaining}).",
                        ]);
                    }
                }

                if ($delivered < $remaining) {
                    $discrepancies[] = 'short';
                }
                if ($delivered === 0) {
                    $discrepancies[] = 'not_delivered';
                }
                if ($cumulativeAccepted > (int) $item->quantity_ordered) {
                    $discrepancies[] = 'over';
                }
                if ($rejected > 0) {
                    $discrepancies[] = 'damaged';
                }

                $receiptLines[$item->id] = [
                    'delivered' => $delivered,
                    'accepted' => $accepted,
                    'rejected' => $rejected,
                    'reject_reason' => $line['reject_reason'] ?? null,
                    'notes' => $line['notes'] ?? null,
                    'item' => $item,
                ];
                $totalAcceptedCost += $accepted * (float) $item->unit_cost;
            }

            if (! $anything) {
                throw ValidationException::withMessages(['received' => 'Every delivery quantity cannot be zero. Enter at least one delivered quantity.']);
            }

            $receiptNumber = $this->newReceiptNumber();
            $receipt = GoodsReceipt::create([
                'receipt_number' => $receiptNumber,
                'purchase_order_id' => $po->id,
                'received_by' => $userId,
                'received_at' => now(),
                'supplier_delivery_receipt_no' => trim($deliveryReceiptNo),
                'supplier_invoice_no' => $invoiceNo ? trim($invoiceNo) : null,
                'notes' => $notes,
                'discrepancy_flags' => array_values(array_unique($discrepancies)),
            ]);

            foreach ($receiptLines as $itemId => $line) {
                $item = $line['item'];
                GoodsReceiptItem::create([
                    'goods_receipt_id' => $receipt->id,
                    'purchase_order_item_id' => $item->id,
                    'quantity_delivered' => $line['delivered'],
                    'quantity_accepted' => $line['accepted'],
                    'quantity_rejected' => $line['rejected'],
                    'reject_reason' => $line['reject_reason'],
                    'notes' => $line['notes'],
                ]);

                $accepted = $line['accepted'];
                $item->update([
                    'quantity_received' => (int) $item->quantity_received + $line['delivered'],
                    'quantity_accepted' => (int) $item->accepted_quantity + $accepted,
                    'quantity_rejected' => (int) $item->quantity_rejected + $line['rejected'],
                ]);

                if ($accepted > 0) {
                    try {
                        $this->stock->in(
                            $item->product,
                            $accepted,
                            'supplier_delivery',
                            $userId,
                            "Accepted on {$receipt->receipt_number} for {$po->po_number}",
                            purchaseOrderId: $po->id,
                            goodsReceiptId: $receipt->id,
                        );
                    } catch (\Throwable $exception) {
                        if ($exception instanceof ValidationException) {
                            throw ValidationException::withMessages([
                                "line_{$item->id}" => "{$item->product->name}: " . implode(' ', collect($exception->errors())->flatten()->all()),
                            ]);
                        }
                        throw $exception;
                    }

                    if ($updateCostPrices) {
                        $item->product->update([
                            'cost_price' => (float) $item->unit_cost,
                        ]);
                    }
                }
            }

            if ($totalAcceptedCost > 0) {
                $category = ExpenseCategory::firstOrCreate(['name' => self::EXPENSE_CATEGORY]);
                Expense::create([
                    'expense_category_id' => $category->id,
                    'amount' => $totalAcceptedCost,
                    'expense_date' => now()->toDateString(),
                    'note' => "Supplier restock {$po->po_number} / {$receipt->receipt_number}",
                    'purchase_order_id' => $po->id,
                    'goods_receipt_id' => $receipt->id,
                    'created_by' => $userId,
                ]);
            }

            $po->refresh('items');
            $outstanding = $po->items->sum(fn(PurchaseOrderItem $item) => $item->remaining_quantity);
            $from = $po->status;
            $po->update([
                'status' => $outstanding > 0 ? 'partially_received' : 'received',
                'received_by' => $userId,
                'received_at' => now(),
                'closed_at' => $outstanding > 0 ? null : now(),
            ]);
            $this->event($po, $userId, 'received', $from, $po->status, 'Goods receipt ' . $receipt->receipt_number);

            return $po->fresh(['items.product', 'goodsReceipts.items', 'supplier']);
        });
    }

    public function closeShort(PurchaseOrder $purchaseOrder, int $adminUserId, string $reason): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $adminUserId, $reason) {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            $admin = User::find($adminUserId);
            if (! $admin || $admin->role !== 'admin') {
                throw ValidationException::withMessages(['status' => 'Only an admin can close a PO short.']);
            }
            if (! in_array($po->status, ['ordered', 'partially_received'], true)) {
                throw ValidationException::withMessages(['status' => 'Only an open PO can be closed short.']);
            }
            if (trim($reason) === '') {
                throw ValidationException::withMessages(['closed_reason' => 'A close-short reason is required.']);
            }
            $from = $po->status;
            $po->update([
                'status' => 'closed_short',
                'closed_at' => now(),
                'closed_reason' => trim($reason),
            ]);
            $this->event($po, $adminUserId, 'closed short', $from, 'closed_short', trim($reason));
            return $po->fresh();
        });
    }

    public function cancel(PurchaseOrder $purchaseOrder, int $userId): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $userId) {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            if ($po->goodsReceipts()->exists()) {
                throw ValidationException::withMessages(['status' => 'A PO with goods receipts cannot be cancelled. Use Close short instead.']);
            }
            if (! in_array($po->status, ['draft', 'pending_approval', 'approved', 'ordered'], true)) {
                throw ValidationException::withMessages(['status' => 'This PO cannot be cancelled in its current status.']);
            }
            $from = $po->status;
            $po->update(['status' => 'cancelled']);
            $this->event($po, $userId, 'cancelled', $from, 'cancelled');
            return $po->fresh();
        });
    }

    private function event(PurchaseOrder $po, ?int $userId, string $action, ?string $from, ?string $to, ?string $note = null): void
    {
        PurchaseOrderEvent::create([
            'purchase_order_id' => $po->id,
            'user_id' => $userId,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    private function newNumber(): string
    {
        $year = now()->format('Y');
        $highest = 0;
        foreach (PurchaseOrder::where('po_number', 'like', "PO-{$year}-%")->pluck('po_number') as $number) {
            $suffix = substr((string) $number, strlen("PO-{$year}-"));
            if (ctype_digit($suffix)) {
                $highest = max($highest, (int) $suffix);
            }
        }
        return 'PO-' . $year . '-' . str_pad((string) ($highest + 1), 4, '0', STR_PAD_LEFT);
    }

    private function newReceiptNumber(): string
    {
        $year = now()->format('Y');
        $highest = 0;
        foreach (GoodsReceipt::where('receipt_number', 'like', "GRN-{$year}-%")->pluck('receipt_number') as $number) {
            $suffix = substr((string) $number, strlen("GRN-{$year}-"));
            if (ctype_digit($suffix)) {
                $highest = max($highest, (int) $suffix);
            }
        }
        return 'GRN-' . $year . '-' . str_pad((string) ($highest + 1), 4, '0', STR_PAD_LEFT);
    }
}
