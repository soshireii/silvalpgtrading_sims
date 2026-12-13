<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GoodsReceipt extends Model
{
    use HasFactory;

    protected $fillable = [
        'receipt_number',
        'purchase_order_id',
        'received_by',
        'received_at',
        'supplier_delivery_receipt_no',
        'supplier_invoice_no',
        'notes',
        'discrepancy_flags',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'discrepancy_flags' => 'array',
        ];
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items()
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    public function expense()
    {
        return $this->hasOne(Expense::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }
}
