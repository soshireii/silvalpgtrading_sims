<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_order_id',
        'product_id',
        'quantity_ordered',
        'quantity_received',
        'quantity_accepted',
        'quantity_rejected',
        'unit_cost',
    ];

    protected function casts(): array
    {
        return ['unit_cost' => 'decimal:2'];
    }

    public function getAcceptedQuantityAttribute(): int
    {
        if ((int) $this->quantity_accepted > 0) {
            return (int) $this->quantity_accepted;
        }
        return (int) ($this->quantity_received ?? 0);
    }

    public function getRejectedQuantityAttribute(): int
    {
        return (int) ($this->quantity_rejected ?? 0);
    }

    public function getRemainingQuantityAttribute(): int
    {
        return max(0, (int) $this->quantity_ordered - $this->accepted_quantity);
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
