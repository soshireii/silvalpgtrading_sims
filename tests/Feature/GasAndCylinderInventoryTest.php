<?php

use App\Models\Cylinder;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PurchaseOrderService;
use App\Services\StockService;
use App\Services\ReportService;
use Database\Seeders\SalesExpenseSeeder;
use App\Notifications\AppNotification;
use Illuminate\Validation\ValidationException;

function inventoryTestUser(string $role = 'admin'): User
{
    return User::create([
        'first_name' => 'Inventory',
        'last_name' => 'Tester',
        'email' => $role . '-inventory-tester@example.com',
        'password' => 'password',
        'role' => $role,
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
}

function inventoryTestCustomer(string $first = 'Test', string $last = 'Customer', string $phone = '09170000000'): array
{
    return ['first_name' => $first, 'last_name' => $last, 'phone' => $phone, 'address' => 'Test address'];
}

function inventoryTestItems(Product $product, bool $hasOwnCylinder, int $quantity = 1): array
{
    return [[
        'product_id' => $product->id,
        'quantity' => $quantity,
        'has_own_cylinder' => $hasOwnCylinder,
    ]];
}

function createInventoryTestProduct(int $gasStock = 10): array
{
    $cylinder = Cylinder::create([
        'name' => '11kg',
        'price' => 1800,
        'is_active' => true,
    ]);

    $product = Product::create([
        'name' => 'Solane',
        'cylinder_id' => $cylinder->id,
        'gas_price' => 950,
        'current_stock' => $gasStock,
        'max_capacity' => 50,
        'reorder_level' => 5,
        'is_active' => true,
    ]);

    return [$product, $cylinder];
}

function inventoryTestSupplier(): Supplier
{
    return Supplier::create(['name' => 'Test Supplier', 'is_active' => true]);
}

it('charges only the gas price when the customer exchanges a cylinder', function () {
    [$product, $cylinder] = createInventoryTestProduct();
    $user = inventoryTestUser();

    $order = app(OrderService::class)->createOrder(
        inventoryTestCustomer(),
        inventoryTestItems($product, true, 2),
        'Test address',
        'cash',
        $user->id,
    );

    expect((float) $order->grand_total)->toBe(1900.0)
        ->and($product->fresh()->current_stock)->toBe(8)
        ->and($order->order_code)->toBe('ORD-001')
        ->and($order->items->first()->cylinder?->id)->toBe($cylinder->id)
        ->and($order->items->first()->unit_cylinder_fee)->toBe('0.00')
        ->and(StockMovement::where('product_id', $product->id)->where('reason', 'sale')->value('quantity_change'))->toBe(-2)
        ->and($cylinder->stockMovements()->where('reason', 'sale')->value('quantity_change'))->toBe(-2);
});

it('adds the selected cylinder size price when the customer buys a cylinder', function () {
    [$product] = createInventoryTestProduct();
    $user = inventoryTestUser();

    $order = app(OrderService::class)->createOrder(
        inventoryTestCustomer(),
        inventoryTestItems($product, false, 2),
        'Test address',
        'cash',
        $user->id,
    );

    expect((float) $order->grand_total)->toBe(5500.0)
        ->and((float) $order->items->first()->line_total)->toBe(5500.0)
        ->and((float) $order->items->first()->unit_gas_price)->toBe(950.0)
        ->and((float) $order->items->first()->unit_cylinder_fee)->toBe(1800.0)
        ->and($product->fresh()->current_stock)->toBe(8);
});

it('reuses the same customer row for repeat orders', function () {
    [$product] = createInventoryTestProduct();
    $user = inventoryTestUser();
    $service = app(OrderService::class);

    $service->createOrder(inventoryTestCustomer(), inventoryTestItems($product, true), 'Test address', 'cash', $user->id);
    $service->createOrder(inventoryTestCustomer(), inventoryTestItems($product, true), 'Test address', 'cash', $user->id);

    expect(\App\Models\Customer::count())->toBe(1)
        ->and(\App\Models\Order::count())->toBe(2);
});

it('uses shared gas stock when checking both exchange and cylinder purchase orders', function () {
    [$product] = createInventoryTestProduct(gasStock: 1);
    $user = inventoryTestUser();

    expect(fn () => app(OrderService::class)->createOrder(
        inventoryTestCustomer(),
        inventoryTestItems($product, false, 2),
        'Test address',
        'cash',
        $user->id,
    ))->toThrow(ValidationException::class);

    expect($product->fresh()->current_stock)->toBe(1)
        ->and(StockMovement::count())->toBe(0);
});

it('counts duplicate gas lines together before reserving shared stock', function () {
    [$product] = createInventoryTestProduct(gasStock: 1);
    $user = inventoryTestUser();
    $items = [
        ...inventoryTestItems($product, false),
        ...inventoryTestItems($product, true),
    ];

    expect(fn () => app(OrderService::class)->createOrder(
        inventoryTestCustomer(),
        $items,
        'Test address',
        'cash',
        $user->id,
    ))->toThrow(ValidationException::class);

    expect($product->fresh()->current_stock)->toBe(1)
        ->and(StockMovement::count())->toBe(0);
});

it('voids completed sales and records the 4W2H cancellation audit', function () {
    [$product] = createInventoryTestProduct();
    $user = inventoryTestUser();
    $service = app(OrderService::class);
    $order = $service->createOrder(
        inventoryTestCustomer(),
        inventoryTestItems($product, true),
        'Test address',
        'cash',
        $user->id,
    );

    $order->update([
        'status' => 'completed',
        'payment_status' => 'paid_in_full',
        'paid_at' => now(),
    ]);

    $service->cancelOrder($order->fresh(), $user->id, 'Wrong gas brand selected');

    expect($order->fresh()->status)->toBe('cancelled')
        ->and($order->fresh()->cancelled_reason)->toBe('Wrong gas brand selected')
        ->and($order->fresh()->cancelled_by)->toBe($user->id)
        ->and($order->fresh()->cancelled_at)->not->toBeNull()
        ->and($product->fresh()->current_stock)->toBe(10);
});

it('restores stock when an order is cancelled, and only once', function () {
    [$product, $cylinder] = createInventoryTestProduct();
    $user = inventoryTestUser();
    $service = app(OrderService::class);
    $order = $service->createOrder(
        inventoryTestCustomer(),
        inventoryTestItems($product, false),
        'Test address',
        'cash',
        $user->id,
    );

    $service->cancelOrder($order, $user->id, 'Customer changed their mind');

    expect($product->fresh()->current_stock)->toBe(10)
        ->and(StockMovement::where('product_id', $product->id)->where('reason', 'order_cancelled')->value('quantity_change'))->toBe(1)
        ->and($cylinder->stockMovements()->where('reason', 'order_cancelled')->value('quantity_change'))->toBe(1);

    expect(fn () => $service->cancelOrder($order->fresh(), $user->id))->toThrow(ValidationException::class);
    expect($product->fresh()->current_stock)->toBe(10);
});

it('records every stock in and stock out in the ledger with the running balance', function () {
    [$product] = createInventoryTestProduct();
    $user = inventoryTestUser();
    $stock = app(StockService::class);

    $stock->in($product, 5, 'correction', $user->id, 'Recount found extra');
    $stock->out($product, 3, 'damaged', $user->id, 'Dropped cylinder');

    expect($product->fresh()->current_stock)->toBe(12);

    $movements = StockMovement::where('product_id', $product->id)->orderBy('id')->get();
    expect($movements->pluck('quantity_change')->all())->toBe([5, -3])
        ->and($movements->pluck('stock_after')->all())->toBe([15, 12])
        ->and($movements->pluck('type')->all())->toBe(['in', 'out']);
});

it('never lets stock go below zero or above capacity', function () {
    [$product] = createInventoryTestProduct(gasStock: 4);
    $user = inventoryTestUser();
    $stock = app(StockService::class);

    expect(fn () => $stock->out($product, 5, 'lost', $user->id))->toThrow(ValidationException::class);
    expect(fn () => $stock->in($product, 47, 'correction', $user->id))->toThrow(ValidationException::class);
    expect(fn () => $stock->out($product, 1, 'sale', $user->id))->not->toThrow(ValidationException::class);
    expect(fn () => $stock->in($product, 1, 'sale', $user->id))->toThrow(ValidationException::class);
    expect($product->fresh()->current_stock)->toBe(3);
});

it('adds stock only when a supplier delivery is checked in, and books the cost as an expense', function () {
    [$product] = createInventoryTestProduct();
    $user = inventoryTestUser();
    $supplier = inventoryTestSupplier();
    $service = app(PurchaseOrderService::class);

    $po = $service->create($supplier->id, [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 1200]], $user->id);
    $po = $service->submit($po, $user->id);
    $po = $service->approve($po, $user->id);
    $po = $service->markOrdered($po, $user->id);

    expect($po->status)->toBe('ordered')
        ->and($product->fresh()->current_stock)->toBe(10)
        ->and(Expense::count())->toBe(0);

    $item = $po->items->first();
    $po = $service->receive($po, [$item->id => ['delivered' => 8, 'accepted' => 8, 'rejected' => 0]], $user->id, 'DR-TEST-001');

    expect($po->status)->toBe('partially_received')
        ->and($product->fresh()->current_stock)->toBe(18)
        ->and(StockMovement::where('purchase_order_id', $po->id)->where('reason', 'supplier_delivery')->value('quantity_change'))->toBe(8)
        ->and((float) Expense::first()->amount)->toBe(9600.0)
        ->and(Expense::first()->category)->toBe('Supplier Restock')
        ->and((float) $po->total_cost)->toBe(9600.0);

    $po = $service->receive($po, [$item->id => ['delivered' => 2, 'accepted' => 2, 'rejected' => 0]], $user->id, 'DR-TEST-002');
    expect($po->status)->toBe('received');
    expect($product->fresh()->current_stock)->toBe(20);
});

it('does not add stock for a cancelled supplier order', function () {
    [$product] = createInventoryTestProduct();
    $user = inventoryTestUser();
    $service = app(PurchaseOrderService::class);
    $po = $service->create(inventoryTestSupplier()->id, [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 1000]], $user->id);

    $po = $service->submit($po, $user->id);
    $po = $service->approve($po, $user->id);
    $po = $service->markOrdered($po, $user->id);

    $service->cancel($po, $user->id);

    expect($po->fresh()->status)->toBe('cancelled')
        ->and($product->fresh()->current_stock)->toBe(10);
    expect(fn () => $service->receive($po->fresh(), [$po->items->first()->id => ['delivered' => 5, 'accepted' => 5, 'rejected' => 0]], $user->id, 'DR-CANCELLED'))->toThrow(ValidationException::class);
});

it('requires approval before goods receipt and supports rejected and close-short quantities', function () {
    [$product] = createInventoryTestProduct(10);
    $admin = inventoryTestUser('admin');
    $cashier = inventoryTestUser('cashier');
    $supplier = inventoryTestSupplier();
    $service = app(PurchaseOrderService::class);

    $po = $service->create($supplier->id, [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 1000]], $cashier->id);
    $po = $service->submit($po, $cashier->id);
    $item = $po->items->first();

    expect(fn () => $service->receive($po, [$item->id => ['delivered' => 5, 'accepted' => 5, 'rejected' => 0]], $cashier->id, 'DR-BLOCKED'))
        ->toThrow(ValidationException::class);

    $po = $service->approve($po, $admin->id);
    $po = $service->markOrdered($po, $admin->id);

    expect(fn () => $service->receive($po, [$item->id => ['delivered' => 11, 'accepted' => 11, 'rejected' => 0]], $cashier->id, 'DR-OVER'))
        ->toThrow(ValidationException::class);

    $po = $service->receive($po, [$item->id => ['delivered' => 10, 'accepted' => 8, 'rejected' => 2, 'reject_reason' => 'Damaged']], $cashier->id, 'DR-PARTIAL');

    expect($po->status)->toBe('partially_received')
        ->and($product->fresh()->current_stock)->toBe(18)
        ->and((float) Expense::latest('id')->first()->amount)->toBe(8000.0);

    $po = $service->closeShort($po, $admin->id, 'Supplier cannot deliver remaining cylinders');
    expect($po->status)->toBe('closed_short')
        ->and($po->closed_reason)->toBe('Supplier cannot deliver remaining cylinders');
});

it('lets the cashier order and check in stock from a supplier through the pages', function () {
    [$product] = createInventoryTestProduct();
    $cashier = inventoryTestUser('cashier');
    $supplier = inventoryTestSupplier();

    $this->actingAs($cashier)->get(route('cashier.inventory.index'))
        ->assertOk()->assertSee('Stock In from Supplier')->assertSee('Solane');

    $this->post(route('purchase-orders.store'), [
        'supplier_id' => $supplier->id,
        'items' => [['product_id' => $product->id, 'quantity' => 6, 'unit_cost' => 1100]],
    ])->assertRedirect();

    expect($product->fresh()->current_stock)->toBe(10)
        ->and(Expense::count())->toBe(0)
        ->and(PurchaseOrder::latest('id')->first()->status)->toBe('draft');

    $this->post(route('stock.out', $product), ['quantity' => 2, 'reason' => 'damaged'])->assertRedirect();
    expect($product->fresh()->current_stock)->toBe(8);

    $this->post(route('stock.out', $product), ['quantity' => 1, 'reason' => 'sale'])->assertSessionHasErrors('reason');
});

it('shows cashier orders from lowest to highest order id', function () {
    [$product] = createInventoryTestProduct(20);
    $cashier = inventoryTestUser('cashier');
    $service = app(OrderService::class);

    $service->createOrder(
        inventoryTestCustomer('First', 'Customer', '09170000101'),
        inventoryTestItems($product, true, 1),
        'Test address',
        'cash',
        $cashier->id,
    );
    $service->createOrder(
        inventoryTestCustomer('Second', 'Customer', '09170000102'),
        inventoryTestItems($product, true, 1),
        'Test address',
        'cash',
        $cashier->id,
    );

    $response = $this->actingAs($cashier)->get(route('cashier.orders.index'));

    $response->assertOk();
    $first = strpos($response->getContent(), 'ORD-001');
    $second = strpos($response->getContent(), 'ORD-002');
    expect($first)->not->toBeFalse()
        ->and($second)->not->toBeFalse()
        ->and($first < $second)->toBeTrue();
});

it('serves database notifications and marks them read', function () {
    $admin = inventoryTestUser('admin');
    $cashier = inventoryTestUser('cashier');
    $admin->notify(new AppNotification(
        'success',
        'New order created',
        'Cashier created order ORD-001.',
        '/admin/orders/1',
    ));

    $this->actingAs($admin)
        ->getJson(route('notifications.index'))
        ->assertOk()
        ->assertJsonPath('unread_count', 1)
        ->assertJsonPath('items.0.title', 'New order created');

    $notification = $admin->notifications()->firstOrFail();
    $this->actingAs($admin)
        ->postJson(route('notifications.read', $notification->id))
        ->assertOk();
    expect($notification->fresh()->read_at)->not->toBeNull();

    $admin->notify(new AppNotification('info', 'Second notice', 'A second notice.', null));
    $this->actingAs($admin)
        ->postJson(route('notifications.read-all'))
        ->assertOk();
    expect($admin->fresh()->unreadNotifications()->count())->toBe(0);
});

it('calculates goods selling price and profit from cost and margin', function () {
    $admin = inventoryTestUser('admin');
    $cylinder = Cylinder::create([
        'name' => 'Margin test cylinder',
        'price' => 500,
        'is_active' => true,
    ]);

    $this->actingAs($admin)->post(route('admin.inventory.store'), [
        'name' => 'Margin Test Gas',
        'cost_price' => 1000,
        'profit_margin' => 20,
        'cylinder_id' => $cylinder->id,
        'current_stock' => 5,
        'max_capacity' => 20,
        'reorder_level' => 5,
    ])->assertRedirect(route('admin.inventory.index'));

    $product = Product::where('name', 'Margin Test Gas')->firstOrFail();
    expect((float) $product->cost_price)->toBe(1000.0)
        ->and((float) $product->profit_margin)->toBe(20.0)
        ->and((float) $product->gas_price)->toBe(1200.0)
        ->and($product->profit_amount)->toBe(200.0);

    $this->actingAs($admin)->from(route('admin.inventory.edit', $product))
        ->put(route('admin.inventory.update', $product), [
            'name' => 'Margin Test Gas',
            'cost_price' => 800,
            'profit_margin' => 25,
            'cylinder_id' => $cylinder->id,
            'max_capacity' => 20,
            'reorder_level' => 5,
        ])->assertRedirect(route('admin.inventory.index'));

    expect((float) $product->fresh()->gas_price)->toBe(1000.0)
        ->and($product->fresh()->profit_amount)->toBe(200.0);

    $this->actingAs($admin)->from(route('admin.inventory.edit', $product))
        ->put(route('admin.inventory.update', $product), [
            'name' => 'Margin Test Gas',
            'cost_price' => 800,
            'profit_margin' => 1001,
            'cylinder_id' => $cylinder->id,
            'max_capacity' => 20,
            'reorder_level' => 5,
        ])
        ->assertSessionHasErrors('profit_margin');
});

it('keeps suppliers owner-only', function () {
    $cashier = inventoryTestUser('cashier');
    $this->actingAs($cashier)->get(route('admin.suppliers.index'))->assertForbidden();

    $admin = inventoryTestUser('admin');
    $this->actingAs($admin)->get(route('admin.suppliers.index'))
        ->assertOk()
        ->assertSee('Contact number')
        ->assertSee('First name')
        ->assertSee('Last name')
        ->assertDontSee('Contact first name')
        ->assertDontSee('Contact last name');

    $this->post(route('admin.suppliers.store'), ['name' => 'New Dealer', 'contact_first_name' => 'Ana', 'contact_last_name' => 'Reyes'])
        ->assertRedirect(route('admin.suppliers.index'));

    expect(Supplier::where('name', 'New Dealer')->value('contact_last_name'))->toBe('Reyes');
});

it('seeds sales and expenses into reports', function () {
    $admin = inventoryTestUser('admin');
    createInventoryTestProduct();

    (new SalesExpenseSeeder)->run();

    expect(Order::where('order_code', 'like', 'ORD-%')->count())->toBe(50)
        ->and(Expense::whereNotNull('note')->count())->toBe(50);

    $uniqueNotes = Expense::where('note', '!=', '')->distinct()->count('note');
    expect($uniqueNotes)->toBeGreaterThanOrEqual(50);

    $seededExpenses = Expense::with('expenseCategory')
        ->whereIn('note', [
            'Fuel for delivery motorcycle',
            'Diesel for delivery vehicle',
            'Motorcycle oil and lubricant',
            'Vehicle tire replacement',
            'Delivery rider fuel allowance',
            'Forklift fuel expense',
            'Cylinder transport fuel cost',
            'Monthly motorcycle maintenance',
            'Delivery vehicle oil change',
            'Road toll for LPG delivery',
            'Vehicle registration expense',
            'Delivery vehicle tire repair',
            'Emergency vehicle fuel',
            'Monthly LPG supplier restock',
            'Replacement regulator inventory',
            'Cylinder safety valve restock',
            'Warehouse LPG product purchase',
            'Emergency cylinder restock',
            'Cylinder seal and valve restock',
            'New cylinder inventory purchase',
            'Bulk LPG refill stock purchase',
            'Supplier restock delivery charge',
            'Cylinder washer restock',
            'Warehouse stock restocking',
            'Safety valve inventory purchase',
            'Replacement cylinder purchase',
            'Cashier monthly salary',
            'Delivery rider monthly salary',
            'Assistant salary payroll',
            'Overtime pay for delivery staff',
            'Employee benefit allowance',
            'Warehouse staff monthly salary',
            'Store assistant overtime',
            'Delivery supervisor payroll',
            'Employee holiday pay',
            'Staff meal allowance',
            'Payroll tax and deductions',
            'Performance bonus',
            'Temporary worker wages',
            'Electric bill',
            'Water bill',
            'Internet service subscription',
            'Phone load for business line',
            'Shop lighting maintenance',
            'Warehouse cleaning supplies',
            'Office printing and paper',
            'Store pest control',
            'Waste disposal fee',
            'Warehouse door lock replacement',
            'Emergency electrical repair',
            'Air ventilation maintenance',
            'General store maintenance',
        ])
        ->get();
    expect($seededExpenses)->toHaveCount(50);
    $categoryDescriptions = [
        'Fuel' => ['Fuel for delivery motorcycle', 'Diesel for delivery vehicle', 'Motorcycle oil and lubricant', 'Vehicle tire replacement', 'Delivery rider fuel allowance', 'Forklift fuel expense', 'Cylinder transport fuel cost', 'Monthly motorcycle maintenance', 'Delivery vehicle oil change', 'Road toll for LPG delivery', 'Vehicle registration expense', 'Delivery vehicle tire repair', 'Emergency vehicle fuel'],
        'Supplier Restock' => ['Monthly LPG supplier restock', 'Replacement regulator inventory', 'Cylinder safety valve restock', 'Warehouse LPG product purchase', 'Emergency cylinder restock', 'Cylinder seal and valve restock', 'New cylinder inventory purchase', 'Bulk LPG refill stock purchase', 'Supplier restock delivery charge', 'Cylinder washer restock', 'Warehouse stock restocking', 'Safety valve inventory purchase', 'Replacement cylinder purchase'],
        'Salaries' => ['Cashier monthly salary', 'Delivery rider monthly salary', 'Assistant salary payroll', 'Overtime pay for delivery staff', 'Employee benefit allowance', 'Warehouse staff monthly salary', 'Store assistant overtime', 'Delivery supervisor payroll', 'Employee holiday pay', 'Staff meal allowance', 'Payroll tax and deductions', 'Performance bonus', 'Temporary worker wages'],
        'Utilities' => ['Electric bill', 'Water bill', 'Internet service subscription', 'Phone load for business line', 'Shop lighting maintenance', 'Warehouse cleaning supplies', 'Office printing and paper', 'Store pest control', 'Waste disposal fee', 'Warehouse door lock replacement', 'Emergency electrical repair', 'Air ventilation maintenance', 'General store maintenance'],
    ];
    foreach ($seededExpenses as $expense) {
        $category = $expense->expenseCategory->name;
        expect(in_array($expense->note, $categoryDescriptions[$category], true))->toBeTrue();
    }

    $reports = app(ReportService::class);
    $filters = $reports->filters(['report' => 'overview']);
    $dataset = $reports->dataset($filters);

    expect(count(array_filter($dataset['orders'], fn (array $order) => str_starts_with($order['order_code'], 'ORD-'))))->toBe(50)
        ->and(count($dataset['expenses']))->toBe(50);

    $salesFilters = $reports->filters(['report' => 'sales']);
    $salesReport = $reports->report($salesFilters, $reports->dataset($salesFilters));
    expect($salesReport['charts'][0]['type'])->toBe('bar')
        ->and(count($salesReport['charts']))->toBe(1)
        ->and(count($salesReport['tables']))->toBe(2)
        ->and($salesReport['tables'][1]['title'])->toBe('Sales line items');

    $expenseFilters = $reports->filters(['report' => 'expenses']);
    $expenseReport = $reports->report($expenseFilters, $reports->dataset($expenseFilters));
    expect($expenseReport['charts'][1]['type'])->toBe('line')
        ->and($expenseReport['tables'][1]['rows'])->not->toBeEmpty();

    $overviewFilters = $reports->filters(['report' => 'overview']);
    $overviewReport = $reports->report($overviewFilters, $reports->dataset($overviewFilters));
    expect($overviewReport['charts'][0]['type'])->toBe('bar')
        ->and($overviewReport['charts'][1]['type'])->toBe('line')
        ->and($overviewReport['tables'][0]['title'])->toBe('Sales breakdown')
        ->and($overviewReport['tables'][1]['title'])->toBe('Expenses breakdown');

    $paymentsFilters = $reports->filters(['report' => 'payments']);
    $paymentsReport = $reports->report($paymentsFilters, $reports->dataset($paymentsFilters));
    expect($paymentsReport['kpis'][0]['value'])->not->toBe('₱0.00')
        ->and($paymentsReport['kpis'][1]['value'])->not->toBe('₱0.00');

    expect(ReportService::TYPES)->toHaveKey('financialStatement');
    $financialFilters = $reports->filters(['report' => 'financialStatement']);
    $financialReport = $reports->report($financialFilters, $reports->dataset($financialFilters));
    expect($financialReport['title'])->toBe('Financial Statement')
        ->and(count($financialReport['kpis']))->toBe(8)
        ->and($financialReport['tables'][6]['title'])->toBe('Income statement')
        ->and($financialReport['tables'][7]['title'])->toContain('financial breakdown');

    $this->actingAs($admin)
        ->get(route('admin.reports.export', ['report' => 'sales']))
        ->assertOk()
        ->assertHeader('content-disposition');

    $this->actingAs($admin)
        ->get(route('admin.reports.export', ['report' => 'financialStatement']))
        ->assertOk()
        ->assertHeader('content-disposition');

    $this->actingAs($admin)
        ->get(route('admin.reports.export', ['report' => 'all']))
        ->assertOk()
        ->assertHeader('content-disposition');
});

it('renders cylinder sizes and gas products linked to them', function () {
    [$product, $cylinder] = createInventoryTestProduct();
    $user = inventoryTestUser();

    $this->actingAs($user)
        ->get(route('admin.inventory.index'))
        ->assertOk()
        ->assertSee('Selling ₱950.00')
        ->assertSee('Profit:')
        ->assertSee('Margin:')
        ->assertSee('Manage cylinders');

    $this->get(route('admin.inventory.create'))
        ->assertOk()
        ->assertSee('Cylinder size')
        ->assertSee('11kg');

    $this->get(route('admin.cylinders.index'))
        ->assertOk()
        ->assertSee('11kg')
        ->assertSee('Solane')
        ->assertSee('1 gas product(s)')
        ->assertSee('Add cylinder size');

    $this->get(route('admin.cylinders.edit', $cylinder))
        ->assertOk()
        ->assertSee('name="name"', escape: false)
        ->assertDontSee('<select', escape: false);

    $this->get(route('admin.orders.create'))->assertRedirect(route('admin.orders.index', ['new' => 1]));

    $this->get(route('admin.orders.index', ['new' => 1]))
        ->assertOk()
        ->assertSee('Take New Order')
        ->assertSee('cylinder_name')
        ->assertSee('1800.00');
});

it('creates reusable cylinder sizes and links gas stock to the selected size', function () {
    $user = inventoryTestUser();
    $this->actingAs($user);

    $this->post(route('admin.cylinders.store'), [
        'name' => '9kg',
        'price' => 1200,
    ])->assertRedirect(route('admin.cylinders.index'));
    $cylinder = Cylinder::where('name', '9kg')->firstOrFail();

    $this->post(route('admin.inventory.store'), [
        'name' => 'Solane',
        'gas_price' => 1800,
        'cylinder_id' => $cylinder->id,
        'current_stock' => 6,
        'max_capacity' => 20,
        'reorder_level' => 4,
    ])->assertRedirect(route('admin.inventory.index'));

    $product = Product::where('name', 'Solane')->firstOrFail();
    expect($product->gas_price)->toBe('1800.00')
        ->and($product->cylinder_id)->toBe($cylinder->id)
        ->and($product->cylinder->name)->toBe('9kg')
        ->and($product->current_stock)->toBe(6)
        ->and(StockMovement::where('product_id', $product->id)->value('quantity_change'))->toBe(6)
        ->and(StockMovement::where('product_id', $product->id)->value('reason'))->toBe('opening_stock');

    $exchangeOrder = app(OrderService::class)->createOrder(
        inventoryTestCustomer('Exchange', 'Customer'),
        inventoryTestItems($product, true),
        'Test address',
        'cash',
        $user->id,
    );
    $buyOrder = app(OrderService::class)->createOrder(
        inventoryTestCustomer('New', 'Customer', '09170000001'),
        inventoryTestItems($product, false),
        'Test address',
        'cash',
        $user->id,
    );

    expect((float) $exchangeOrder->grand_total)->toBe(1800.0)
        ->and((float) $buyOrder->grand_total)->toBe(3000.0)
        ->and($product->fresh()->current_stock)->toBe(4);

    $this->put(route('admin.cylinders.update', $cylinder), [
        'name' => '9kg Solane',
        'price' => 1250,
    ])->assertRedirect(route('admin.cylinders.index'));

    expect($product->fresh()->cylinder->name)->toBe('9kg Solane')
        ->and($product->fresh()->cylinder->price)->toBe('1250.00');
});
