<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\PurchaseOrderService;
use Illuminate\Http\Request;

/** Stock-in orders placed with suppliers (shared by owner and cashier). */
class PurchaseOrderController extends Controller
{
    public function __construct(protected PurchaseOrderService $purchaseOrders) {}

    public function index(Request $request)
    {
        $query = PurchaseOrder::with('supplier', 'items.product');

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }
        if ($request->boolean('waiting_approval') && $request->user()->role === 'admin') {
            $query->where('status', 'pending_approval');
        }

        $orders = $query->latest()->paginate(15)->withQueryString();
        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $statusCounts = PurchaseOrder::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->all();
        $waitingApprovalCount = $request->user()->role === 'admin'
            ? PurchaseOrder::where('status', 'pending_approval')->count()
            : 0;

        return view('purchase-orders.index', compact('orders', 'suppliers', 'products', 'statusCounts', 'waitingApprovalCount'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'expected_date' => 'nullable|date|after_or_equal:today',
            'notes' => 'nullable|string|max:500',
            'payment_terms' => 'nullable|string|max:255',
            'receive_now' => 'nullable|boolean',
            'supplier_delivery_receipt_no' => 'nullable|required_if:receive_now,1|string|max:255',
            'supplier_invoice_no' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_cost' => 'required|numeric|min:0',
        ]);

        $receiveNow = $request->boolean('receive_now');
        if ($receiveNow && $request->user()->role !== 'admin') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'receive_now' => 'Only the admin can create an approved purchase order and receive it immediately.',
            ]);
        }

        $po = $this->purchaseOrders->create(
            (int) $validated['supplier_id'],
            $validated['items'],
            $request->user()->id,
            $validated['expected_date'] ?? null,
            $validated['notes'] ?? null,
            $validated['payment_terms'] ?? null,
        );

        if ($receiveNow) {
            $po = $this->purchaseOrders->submit($po, $request->user()->id);
            $po = $this->purchaseOrders->approve($po, $request->user()->id);
            $po = $this->purchaseOrders->markOrdered($po, $request->user()->id);
            $lines = [];
            foreach ($po->items as $item) {
                $quantity = (int) $item->quantity_ordered;
                $lines[$item->id] = [
                    'delivered' => $quantity,
                    'accepted' => $quantity,
                    'rejected' => 0,
                ];
            }
            $po = $this->purchaseOrders->receive(
                $po,
                $lines,
                $request->user()->id,
                $validated['supplier_delivery_receipt_no'],
                $validated['supplier_invoice_no'] ?? null,
                $validated['notes'] ?? null,
                false,
            );

            return redirect()->route('purchase-orders.show', $po)
                ->with('success', "{$po->po_number} approved and received. The goods were added to inventory.");
        }

        return redirect()->route('purchase-orders.show', $po)
            ->with('success', "{$po->po_number} created. Check it in when the supplier delivers.");
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(
            'supplier',
            'items.product',
            'requestedBy',
            'approvedBy',
            'orderedBy',
            'receivedBy',
            'expenses',
            'goodsReceipts.receiver',
            'goodsReceipts.items.purchaseOrderItem.product',
            'events.user',
        );

        return view('purchase-orders.show', ['order' => $purchaseOrder]);
    }

    public function receive(Request $request, PurchaseOrder $purchaseOrder)
    {
        $validated = $request->validate([
            'supplier_delivery_receipt_no' => 'required|string|max:255',
            'supplier_invoice_no' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'over_receipt_reason' => 'nullable|string|max:500',
            'update_cost_prices' => 'nullable|boolean',
            'lines' => 'required|array',
            'lines.*.delivered' => 'required|integer|min:0',
            'lines.*.accepted' => 'required|integer|min:0',
            'lines.*.rejected' => 'required|integer|min:0',
            'lines.*.reject_reason' => 'nullable|string|max:500',
            'lines.*.notes' => 'nullable|string|max:500',
        ]);

        $this->purchaseOrders->receive(
            $purchaseOrder,
            $validated['lines'],
            $request->user()->id,
            $validated['supplier_delivery_receipt_no'],
            $validated['supplier_invoice_no'] ?? null,
            $validated['notes'] ?? null,
            $request->boolean('update_cost_prices'),
            $validated['over_receipt_reason'] ?? null,
        );

        return back()->with('success', "{$purchaseOrder->po_number} goods receipt recorded.");
    }

    public function submit(PurchaseOrder $purchaseOrder, Request $request)
    {
        $this->purchaseOrders->submit($purchaseOrder, $request->user()->id);
        return back()->with('success', "{$purchaseOrder->po_number} submitted for approval.");
    }

    public function approve(PurchaseOrder $purchaseOrder, Request $request)
    {
        $this->purchaseOrders->approve($purchaseOrder, $request->user()->id);
        return back()->with('success', "{$purchaseOrder->po_number} approved.");
    }

    public function reject(PurchaseOrder $purchaseOrder, Request $request)
    {
        $validated = $request->validate([
            'rejected_reason' => 'required|string|min:3|max:500',
        ]);
        $this->purchaseOrders->reject($purchaseOrder, $request->user()->id, $validated['rejected_reason']);
        return back()->with('success', "{$purchaseOrder->po_number} rejected.");
    }

    public function markOrdered(PurchaseOrder $purchaseOrder, Request $request)
    {
        $this->purchaseOrders->markOrdered($purchaseOrder, $request->user()->id);
        return back()->with('success', "{$purchaseOrder->po_number} marked ordered and sent to the supplier.");
    }

    public function cancel(PurchaseOrder $purchaseOrder, Request $request)
    {
        $this->purchaseOrders->cancel($purchaseOrder, $request->user()->id);

        return back()->with('success', "{$purchaseOrder->po_number} cancelled.");
    }

    public function closeShort(PurchaseOrder $purchaseOrder, Request $request)
    {
        $validated = $request->validate([
            'closed_reason' => 'required|string|min:3|max:500',
        ]);
        $this->purchaseOrders->closeShort($purchaseOrder, $request->user()->id, $validated['closed_reason']);
        return back()->with('success', "{$purchaseOrder->po_number} closed short.");
    }
}
