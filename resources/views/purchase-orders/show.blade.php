<x-app-layout title="{{ $order->po_number }}" header="Supplier Order {{ $order->po_number }}">
    <div class="mb-4">
        <a href="{{ route('purchase-orders.index') }}" class="text-sm text-maroon-600 hover:underline">← Back to supplier orders</a>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                    <div>
                        <h2 class="font-semibold text-gray-900">Purchase order items</h2>
                        <p class="text-xs text-gray-500">{{ $order->po_number }} · {{ $order->supplier->name }}</p>
                    </div>
                    <x-badge :color="$order->is_overdue ? 'yellow' : $order->status_color" :label="$order->is_overdue ? 'Overdue' : $order->status_label" />
                </div>
                <div class="overflow-x-auto p-5">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 text-gray-500">
                                <th class="py-2 pr-3 font-medium">Gas</th>
                                <th class="py-2 pr-3 font-medium">Ordered</th>
                                <th class="py-2 pr-3 font-medium">Received</th>
                                <th class="py-2 pr-3 font-medium">Rejected</th>
                                <th class="py-2 pr-3 font-medium">Remaining</th>
                                <th class="py-2 pr-3 font-medium">Unit cost</th>
                                <th class="py-2 text-right font-medium">Line total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($order->items as $item)
                            <tr class="border-b border-gray-50">
                                <td class="py-3 pr-3 text-gray-800">{{ $item->product->name }}</td>
                                <td class="py-3 pr-3 text-gray-600">{{ $item->quantity_ordered }}</td>
                                <td class="py-3 pr-3 text-gray-600">{{ $item->accepted_quantity }}</td>
                                <td class="py-3 pr-3 text-status-danger">{{ $item->rejected_quantity }}</td>
                                <td class="py-3 pr-3 text-gray-600">{{ $item->remaining_quantity }}</td>
                                <td class="py-3 pr-3 text-gray-600">₱{{ number_format($item->unit_cost, 2) }}</td>
                                <td class="py-3 text-right font-medium text-gray-800">₱{{ number_format($item->accepted_quantity * $item->unit_cost, 2) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @if(in_array($order->status, ['ordered', 'partially_received']) && auth()->user()->isAdmin())
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="mb-4 font-semibold text-gray-900">Record goods receipt</h2>
                @if($errors->any())
                <div class="mb-4 rounded-lg border border-red-200 bg-status-danger-bg px-4 py-3 text-sm text-status-danger">
                    @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
                @endif
                <form method="POST" action="{{ route('purchase-orders.receive', $order) }}" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Supplier delivery receipt no. <span class="text-status-danger">*</span></label>
                            <input type="text" name="supplier_delivery_receipt_no" value="{{ old('supplier_delivery_receipt_no') }}" required maxlength="255"
                                   class="w-full rounded-lg border-gray-300 text-sm focus:border-maroon-500 focus:ring-maroon-500">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Supplier invoice no.</label>
                            <input type="text" name="supplier_invoice_no" value="{{ old('supplier_invoice_no') }}" maxlength="255"
                                   class="w-full rounded-lg border-gray-300 text-sm focus:border-maroon-500 focus:ring-maroon-500">
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-100 text-gray-500">
                                    <th class="py-2 pr-2 font-medium">Gas</th>
                                    <th class="py-2 pr-2 font-medium">Remaining</th>
                                    <th class="py-2 pr-2 font-medium">Delivered</th>
                                    <th class="py-2 pr-2 font-medium">Accepted</th>
                                    <th class="py-2 pr-2 font-medium">Rejected</th>
                                    <th class="py-2 font-medium">Reject reason</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($order->items as $item)
                                <tr class="border-b border-gray-50">
                                    <td class="py-2.5 pr-2 text-gray-800">{{ $item->product->name }}</td>
                                    <td class="py-2.5 pr-2 text-gray-600">{{ $item->remaining_quantity }}</td>
                                    <td class="py-2.5 pr-2"><input type="number" min="0" max="999999" name="lines[{{ $item->id }}][delivered]" value="{{ old("lines.{$item->id}.delivered", 0) }}" required class="w-20 rounded-lg border-gray-300 text-sm"></td>
                                    <td class="py-2.5 pr-2"><input type="number" min="0" max="999999" name="lines[{{ $item->id }}][accepted]" value="{{ old("lines.{$item->id}.accepted", 0) }}" required class="w-20 rounded-lg border-gray-300 text-sm"></td>
                                    <td class="py-2.5 pr-2"><input type="number" min="0" max="999999" name="lines[{{ $item->id }}][rejected]" value="{{ old("lines.{$item->id}.rejected", 0) }}" required class="w-20 rounded-lg border-gray-300 text-sm"></td>
                                    <td class="py-2.5"><input type="text" name="lines[{{ $item->id }}][reject_reason]" value="{{ old("lines.{$item->id}.reject_reason") }}" maxlength="500" placeholder="Required if rejected" class="w-full rounded-lg border-gray-300 text-sm"></td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if(auth()->user()->isAdmin())
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Admin over-receipt reason (required only if accepted exceeds ordered)</label>
                        <input type="text" name="over_receipt_reason" value="{{ old('over_receipt_reason') }}" maxlength="500"
                               class="w-full rounded-lg border-gray-300 text-sm focus:border-maroon-500 focus:ring-maroon-500">
                    </div>
                    @endif
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Receipt notes</label>
                        <textarea name="notes" rows="2" maxlength="1000" class="w-full rounded-lg border-gray-300 text-sm">{{ old('notes') }}</textarea>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="update_cost_prices" value="1" class="rounded border-gray-300 text-maroon-600">
                        Update product cost price to latest accepted unit cost
                    </label>
                    <button type="submit" class="bg-maroon-600 hover:bg-maroon-700 text-white text-sm font-medium px-5 py-2.5 rounded-lg">
                        Record goods receipt
                    </button>
                </form>
            </div>
            @elseif(in_array($order->status, ['ordered', 'partially_received']) && auth()->user()->isCashier())
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="mb-4 font-semibold text-gray-900">Record goods receipt</h2>
                @if($errors->any())
                <div class="mb-4 rounded-lg border border-red-200 bg-status-danger-bg px-4 py-3 text-sm text-status-danger">
                    @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
                @endif
                <form method="POST" action="{{ route('purchase-orders.receive', $order) }}" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <input type="text" name="supplier_delivery_receipt_no" value="{{ old('supplier_delivery_receipt_no') }}" required maxlength="255" placeholder="Supplier delivery receipt no." class="w-full rounded-lg border-gray-300 text-sm">
                        <input type="text" name="supplier_invoice_no" value="{{ old('supplier_invoice_no') }}" maxlength="255" placeholder="Supplier invoice no." class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    @foreach($order->items as $item)
                    <div class="grid grid-cols-2 gap-3 rounded-lg border border-gray-100 p-3 sm:grid-cols-5">
                        <div class="col-span-2 text-sm font-medium text-gray-800 sm:col-span-1">{{ $item->product->name }} — remaining {{ $item->remaining_quantity }}</div>
                        <input type="number" min="0" name="lines[{{ $item->id }}][delivered]" value="0" required placeholder="Delivered" class="rounded-lg border-gray-300 text-sm">
                        <input type="number" min="0" name="lines[{{ $item->id }}][accepted]" value="0" required placeholder="Accepted" class="rounded-lg border-gray-300 text-sm">
                        <input type="number" min="0" name="lines[{{ $item->id }}][rejected]" value="0" required placeholder="Rejected" class="rounded-lg border-gray-300 text-sm">
                        <input type="text" name="lines[{{ $item->id }}][reject_reason]" maxlength="500" placeholder="Reject reason" class="rounded-lg border-gray-300 text-sm">
                    </div>
                    @endforeach
                    <textarea name="notes" rows="2" maxlength="1000" placeholder="Receipt notes" class="w-full rounded-lg border-gray-300 text-sm">{{ old('notes') }}</textarea>
                    <button type="submit" class="bg-maroon-600 hover:bg-maroon-700 text-white text-sm font-medium px-5 py-2.5 rounded-lg">Record goods receipt</button>
                </form>
            </div>
            @endif

            @if($order->goodsReceipts->isNotEmpty())
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="mb-4 font-semibold text-gray-900">Goods receipts</h2>
                @foreach($order->goodsReceipts as $receipt)
                <div class="mb-4 rounded-lg border border-gray-100 p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="font-medium text-gray-900">{{ $receipt->receipt_number }}</p>
                            <p class="text-xs text-gray-500">{{ $receipt->received_at->format('M j, Y g:i A') }} by {{ $receipt->receiver->name ?? '—' }}</p>
                        </div>
                        @if($receipt->discrepancy_flags)
                        <div class="flex flex-wrap gap-1">
                            @foreach($receipt->discrepancy_flags as $flag)<span class="rounded bg-status-warning-bg px-2 py-1 text-xs text-status-warning">{{ str_replace('_', ' ', ucfirst($flag)) }}</span>@endforeach
                        </div>
                        @endif
                    </div>
                    <p class="mt-2 text-xs text-gray-500">DR: {{ $receipt->supplier_delivery_receipt_no ?: '—' }} · Invoice: {{ $receipt->supplier_invoice_no ?: '—' }}</p>
                    @if($receipt->items->isNotEmpty())
                    <table class="mt-3 w-full text-sm">
                        <thead><tr class="border-b text-gray-500"><th>Gas</th><th>Delivered</th><th>Accepted</th><th>Rejected</th><th>Reject reason</th></tr></thead>
                        <tbody>
                            @foreach($receipt->items as $receiptItem)
                            <tr class="border-b border-gray-50"><td>{{ $receiptItem->purchaseOrderItem->product->name }}</td><td>{{ $receiptItem->quantity_delivered }}</td><td>{{ $receiptItem->quantity_accepted }}</td><td>{{ $receiptItem->quantity_rejected }}</td><td>{{ $receiptItem->reject_reason ?: '—' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                    @endif
                </div>
                @endforeach
            </div>
            @endif
        </div>

        <div class="space-y-6">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 font-semibold text-gray-900">Supplier &amp; workflow</h2>
                <p class="text-sm font-medium text-gray-800">{{ $order->supplier->name }}</p>
                @if($order->supplier->contact_name)<p class="text-sm text-gray-500">{{ $order->supplier->contact_name }}</p>@endif
                @if($order->supplier->phone)<p class="text-sm text-gray-500">{{ $order->supplier->phone }}</p>@endif
                <div class="mt-3 space-y-1 border-t border-gray-100 pt-3 text-xs text-gray-500">
                    <p>Requester: {{ $order->requestedBy->name ?? $order->orderedBy->name ?? '—' }}</p>
                    <p>Approver: {{ $order->approvedBy->name ?? '—' }}</p>
                    <p>Submitted: {{ $order->submitted_at?->format('M j, Y g:i A') ?? '—' }}</p>
                    @if($order->expected_date)<p>Expected: {{ $order->expected_date->format('M j, Y') }}</p>@endif
                    @if($order->payment_terms)<p>Payment terms: {{ $order->payment_terms }}</p>@endif
                </div>
                @if($order->notes)<p class="mt-3 text-xs italic text-gray-500">{{ $order->notes }}</p>@endif
            </div>

            @if($order->status === 'draft')
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <form method="POST" action="{{ route('purchase-orders.submit', $order) }}" data-confirm="Submit this purchase request for approval?">
                    @csrf
                    <button type="submit" class="w-full rounded-lg bg-maroon-600 px-4 py-2.5 text-sm font-medium text-white">Submit for approval</button>
                </form>
                @if(auth()->user()->isAdmin())
                <form method="POST" action="{{ route('admin.purchase-orders.cancel', $order) }}" data-confirm="Cancel this draft purchase request?">
                    @csrf <button type="submit" class="mt-3 w-full rounded-lg bg-status-danger-bg px-4 py-2.5 text-sm font-medium text-status-danger">Cancel</button>
                </form>
                @endif
            </div>
            @endif

            @if(auth()->user()->isAdmin() && $order->status === 'pending_approval')
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm space-y-3">
                <form method="POST" action="{{ route('admin.purchase-orders.approve', $order) }}" data-confirm="Approve this purchase request?"><button type="submit" class="w-full rounded-lg bg-status-success px-4 py-2.5 text-sm font-medium text-white">Approve</button>@csrf</form>
                <form method="POST" action="{{ route('admin.purchase-orders.reject', $order) }}" data-confirm="Reject this purchase request?">
                    @csrf
                    <input type="text" name="rejected_reason" required maxlength="500" placeholder="Rejection reason" class="mb-2 w-full rounded-lg border-gray-300 text-sm">
                    <button type="submit" class="w-full rounded-lg bg-status-danger-bg px-4 py-2.5 text-sm font-medium text-status-danger">Reject</button>
                </form>
            </div>
            @endif

            @if(auth()->user()->isAdmin() && $order->status === 'approved')
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <form method="POST" action="{{ route('admin.purchase-orders.mark-ordered', $order) }}" data-confirm="Mark this purchase order as sent to the supplier?">
                    @csrf <button type="submit" class="w-full rounded-lg bg-maroon-600 px-4 py-2.5 text-sm font-medium text-white">Mark as ordered</button>
                </form>
            </div>
            @endif

            @if(auth()->user()->isAdmin() && in_array($order->status, ['ordered', 'partially_received']))
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <form method="POST" action="{{ route('admin.purchase-orders.close-short', $order) }}" data-confirm="Close this PO short?">
                    @csrf
                    <input type="text" name="closed_reason" required maxlength="500" placeholder="Close-short reason" class="mb-2 w-full rounded-lg border-gray-300 text-sm">
                    <button type="submit" class="w-full rounded-lg bg-status-danger-bg px-4 py-2.5 text-sm font-medium text-status-danger">Close short</button>
                </form>
            </div>
            @endif

            @if(auth()->user()->isAdmin() && in_array($order->status, ['draft', 'pending_approval', 'approved', 'ordered'], true) && ! $order->goodsReceipts->isNotEmpty())
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <form method="POST" action="{{ route('admin.purchase-orders.cancel', $order) }}" data-confirm="Cancel this purchase order?">
                    @csrf <button type="submit" class="w-full rounded-lg bg-status-danger-bg px-4 py-2.5 text-sm font-medium text-status-danger">Cancel PO</button>
                </form>
            </div>
            @endif

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 font-semibold text-gray-900">Audit timeline</h2>
                <div class="space-y-3">
                    @forelse($order->events as $event)
                    <div class="border-l-2 border-maroon-200 pl-3">
                        <p class="text-sm font-medium text-gray-800">{{ ucfirst($event->action) }}</p>
                        <p class="text-xs text-gray-500">{{ $event->user->name ?? 'System' }} · {{ $event->created_at->format('M j, Y g:i A') }}</p>
                        @if($event->note)<p class="mt-1 text-xs text-gray-500">{{ $event->note }}</p>@endif
                        @if($event->from_status || $event->to_status)<p class="text-xs text-gray-400">{{ $event->from_status ?: '—' }} → {{ $event->to_status ?: '—' }}</p>@endif
                    </div>
                    @empty
                    <p class="text-xs text-gray-400">No audit events yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
