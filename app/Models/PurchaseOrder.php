<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A stock-in order placed with a supplier. */
class PurchaseOrder extends Model
{
    use HasFactory;

    public const STATUSES = [
        'draft',
        'pending_approval',
        'approved',
        'ordered',
        'partially_received',
        'received',
        'rejected',
        'cancelled',
        'closed_short',
    ];

    protected $fillable = [
        'po_number',
        'supplier_id',
        'status',
        'order_date',
        'expected_date',
        'ordered_by',
        'received_by',
        'received_at',
        'notes',
        'requested_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'rejected_reason',
        'ordered_at',
        'payment_terms',
        'closed_at',
        'closed_reason',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_date' => 'date',
            'received_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'ordered_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function orderedBy()
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function goodsReceipts()
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function events()
    {
        return $this->hasMany(PurchaseOrderEvent::class)->latest('created_at');
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function expense()
    {
        return $this->hasMany(Expense::class);
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    /** What this order costs: ordered quantities while open, what actually arrived once received. */
    public function getTotalCostAttribute(): string
    {
        $total = $this->items->sum(function (PurchaseOrderItem $item) {
            $qty = in_array($this->status, ['received', 'partially_received', 'closed_short'], true)
                ? $item->accepted_quantity
                : $item->quantity_ordered;

            return $qty * (float) $item->unit_cost;
        });

        return number_format($total, 2, '.', '');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'Draft',
            'pending_approval' => 'Waiting for approval',
            'approved' => 'Approved',
            'ordered' => 'Ordered / sent to supplier',
            'partially_received' => 'Partially received',
            'received' => 'Received / closed',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
            'closed_short' => 'Closed short',
            default => ucfirst($this->status),
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'received' => 'green',
            'ordered', 'approved', 'partially_received', 'pending_approval' => 'yellow',
            'cancelled' => 'red',
            'rejected', 'closed_short' => 'yellow',
            default => 'gray',
        };
    }

    /** Ordered but past its expected delivery date. */
    public function getIsOverdueAttribute(): bool
    {
        return in_array($this->status, ['ordered', 'partially_received'], true) && $this->expected_date?->lt(today());
    }
}
