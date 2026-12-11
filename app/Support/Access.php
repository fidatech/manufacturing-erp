<?php

namespace App\Support;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/**
 * Who may do what, screen by screen.
 *
 * Every screen has its own switches: view (open it and read it), create (add new), edit, delete (or cancel),
 * print (Print, PDF and Excel), and some have more (see balances, see cost prices, see stock value ...).
 * A permission is "screen.action", e.g. customer.view, customer.create, sale_invoice.print, dashboard.money.
 *
 * Every request is checked (App\Http\Middleware\EnforceAccess): a page, a save, a delete, a print or an export
 * needs its permission. Pages are cleaned before they are sent: buttons, links, forms and "+ New" boxes that lead
 * where the person may not go are taken out, and so is anything marked data-can="permission" that they may not see.
 * The Administrator role may do everything.
 */
class Access
{
    /** Extras that are about what a person may see, not what they may do. */
    private const SEEING = ['balance', 'cost', 'value', 'salary', 'internal', 'external'];

    public const SUPPLIER_KINDS = ['internal' => 'Internal', 'external' => 'External'];

    public const ACTIONS = [
        'view' => 'View',
        'create' => 'Add',
        'edit' => 'Edit',
        'delete' => 'Delete / cancel',
        'print' => 'Print, PDF, Excel',
    ];

    /**
     * group => [screen => [label, actions, extras (key => label), old module]].
     * The old module is the switch a role had before these screens existed (sales.view, sales.manage ...).
     */
    public static function catalogue(): array
    {
        $crud = ['view', 'create', 'edit', 'delete', 'print'];
        $papers = ['view', 'create', 'delete', 'print'];
        $list = ['view', 'create', 'edit', 'delete'];
        $balance = ['balance' => 'See balances and statements'];

        return [
            'Dashboard' => [
                // the dashboard opens for everyone signed in; each part of it has its own switch
                'dashboard' => ['Dashboard', [], [
                    'sales' => 'Sales today and this month, best sellers',
                    'money' => 'Money we have (cash boxes, banks, sarafi)',
                    'owed' => 'Who owes us and whom we owe',
                    'stock' => 'Stock value and items running low',
                    'charts' => 'Charts of sales and purchases',
                    'lists' => 'To deliver, goods on the way, laboratory, expiring',
                ], null],
            ],
            'Accounts' => [
                'customer' => ['Customers', $crud, $balance, 'accounts'],
                'customer_category' => ['Customer categories', $list, [], 'accounts'],
                // which suppliers a person sees at all: internal, external or both (lists, purchases, payments, reports)
                'supplier' => ['Suppliers', $crud, $balance + ['internal' => 'Internal suppliers', 'external' => 'External suppliers'], 'accounts'],
                'cash' => ['Cash boxes', $crud, $balance, 'accounts'],
                'bank' => ['Banks', $crud, $balance, 'accounts'],
                'sarafi' => ['Sarafi', $crud, $balance, 'accounts'],
                'warehouse_manager' => ['Warehouse managers', $crud, $balance, 'accounts'],
                'liability' => ['Loans and liabilities', $crud, $balance, 'accounts'],
                'chart' => ['Chart of accounts', ['view', 'print'], ['balance' => 'Statements of the system accounts (stock, sales, capital ...)'], 'accounts'],
            ],
            'Sales' => [
                'sale_quotation' => ['Sale quotations', $papers, [], 'sales'],
                'sale_order' => ['Sale orders', $papers, [], 'sales'],
                'sale_invoice' => ['Sales bills', $papers, ['deliver' => 'Delivery: dispatched and delivered'], 'sales'],
                'sale_return' => ['Sale returns', $papers, [], 'sales'],
                'price_list' => ['Customer price lists', $list, [], 'sales'],
            ],
            'Purchases' => [
                'purchase_request' => ['Purchase requests', $papers, [], 'purchases'],
                'purchase_quotation' => ['Purchase quotations', $papers, [], 'purchases'],
                'purchase_order' => ['Purchase orders', $papers, ['receive' => 'Goods received (GRN)'], 'purchases'],
                'purchase_invoice' => ['Purchase bills', $papers, ['receive' => 'Goods received (GRN)'], 'purchases'],
                'purchase_return' => ['Purchase returns', $papers, [], 'purchases'],
            ],
            'Products and stock' => [
                'product' => ['Products', $crud, ['cost' => 'See cost prices'], 'items'],
                'raw' => ['Raw materials and packing', $crud, ['cost' => 'See cost prices'], 'items'],
                'item_group' => ['Item groups', $list, [], 'items'],
                'stock' => ['Stock on hand', ['view', 'print'], ['value' => 'See the value of the stock'], 'inventory'],
                'stock_card' => ['Stock card', ['view', 'print'], [], 'inventory'],
                'stock_batch' => ['Batches and expiry', ['view', 'print'], [], 'inventory'],
                'stock_transfer' => ['Transfers between warehouses', $papers, [], 'inventory'],
                'stock_count' => ['Physical count', $papers, [], 'inventory'],
                'stock_opening' => ['Opening stock', $papers, [], 'inventory'],
            ],
            'Manufacturing' => [
                'recipe' => ['Recipes and formulas', $crud, ['cost' => 'See costs'], 'production'],
                'production' => ['Production batches', $papers, ['cost' => 'See costs'], 'production'],
                'materials' => ['Materials check', ['view', 'print'], [], 'production'],
                'production_report' => ['Production report', ['view', 'print'], [], 'production'],
            ],
            'Laboratory' => [
                'lab' => ['Lab tests', ['view', 'create', 'delete', 'print'], [], 'lab'],
                'qc_parameter' => ['Things to check (lab list)', $list, [], 'lab'],
            ],
            'Money' => [
                'money' => ['Money in and out (list, receipts)', ['view', 'delete', 'print'], [], 'money'],
                'money_in' => ['Money in', ['create'], [], 'money'],
                'money_out' => ['Money out', ['create'], [], 'money'],
                'transfer' => ['Transfer between accounts', ['create'], [], 'money'],
                'expense' => ['Expenses', ['view', 'create', 'delete', 'print'], [], 'money'],
                'expense_category' => ['Expense categories', $crud, $balance, 'accounts'],
                'income' => ['Income categories', $crud, $balance, 'accounts'],
                'exchange' => ['Currency exchange', $crud, [], 'money'],
                'shareholder' => ['Shareholders', $crud, $balance, 'accounts'],
                'capital' => ['Capital and money taken out', ['view'], [], 'money'],
                'profit' => ['Profit sharing', ['view', 'create'], [], 'money'],
                'dead_cash' => ['Dead cash (write-offs)', ['view', 'create', 'delete', 'print'], [], 'money'],
                'petty_cash' => ['Petty cash', ['view', 'print'], [], 'money'],
                'journal' => ['Day book and journal entries', ['view', 'create', 'delete', 'print'], [], 'journal'],
            ],
            'Assets' => [
                'asset' => ['Assets', ['view', 'create', 'delete', 'print'], ['depreciate' => 'Depreciation and amortization'], 'assets'],
                'asset_category' => ['Asset categories', $list, [], 'setup'],
            ],
            'Human resources' => [
                'employee' => ['Employees', $crud, $balance + ['salary' => 'See salaries'], 'hr'],
                'department' => ['Departments', $list, [], 'hr'],
                'designation' => ['Designations', $list, [], 'hr'],
                'hr_leave' => ['Leave', $crud, [], 'hr'],
                'hr_appraisals' => ['Performance appraisal', $crud, [], 'hr'],
                'hr_contracts' => ['Employee contracts', $crud, [], 'hr'],
                'hr_shifts' => ['Shift scheduling', $crud, [], 'hr'],
                'hr_overtime' => ['Overtime requests', $crud, [], 'hr'],
                'hr_adjustments' => ['Allowances and deductions', $crud, [], 'hr'],
                'attendance' => ['Attendance', ['view', 'edit', 'print'], [], 'hr'],
                'payroll' => ['Payroll', ['view', 'create', 'delete', 'print'], [], 'hr'],
                'hr_document' => ['Employee documents', ['view', 'create', 'delete'], [], 'hr'],
            ],
            'Reports' => [
                'report_profit' => ['Profit and loss', ['view', 'print'], [], 'reports'],
                'report_balance' => ['Balance sheet', ['view', 'print'], [], 'reports'],
                'report_trial' => ['Trial balance', ['view', 'print'], [], 'reports'],
                'report_cash' => ['Cash flow', ['view', 'print'], [], 'reports'],
                'report_balances' => ['Who owes whom', ['view', 'print'], [], 'reports'],
                'report_sales' => ['Sales report', ['view', 'print'], [], 'reports'],
                'report_purchases' => ['Purchases report', ['view', 'print'], [], 'reports'],
                'report_transactions' => ['Transactions by module', ['view', 'print'], [], 'reports'],
                'report_customers' => ['Customers report', ['view', 'print'], [], 'reports'],
                'report_suppliers' => ['Suppliers report', ['view', 'print'], [], 'reports'],
                'report_shareholders' => ['Shareholder statements', ['view', 'print'], [], 'reports'],
                'report_debtors' => ['Debtors', ['view', 'print'], [], 'reports'],
                'report_creditors' => ['Creditors', ['view', 'print'], [], 'reports'],
            ],
            'Office' => [
                'document' => ['Documents and files', ['view', 'create', 'delete'], [], 'documents'],
                'document_type' => ['Document types', $list, [], 'documents'],
                'company' => ['Company details and logos', ['view', 'edit'], [], 'setup'],
                'currency' => ['Currencies', $list, [], 'setup'],
                'rate' => ['Exchange rates', $list, [], 'setup'],
                'warehouse' => ['Warehouses', $list, [], 'setup'],
                'unit' => ['Units', $list, [], 'setup'],
                'account_type' => ['Kinds of account', $list, [], 'setup'],
                'user' => ['Users', $list, [], 'users'],
                'role' => ['Roles and permissions', $list, [], 'users'],
                'audit' => ['Audit log', ['view'], [], 'audit'],
            ],
        ];
    }

    /** screen => [label, actions, extras, old module, group] */
    public static function screens(): array
    {
        static $screens = null;
        if ($screens === null) {
            $screens = [];
            foreach (self::catalogue() as $group => $items) {
                foreach ($items as $key => [$label, $actions, $extras, $module]) {
                    $screens[$key] = [$label, $actions, $extras, $module, $group];
                }
            }
        }

        return $screens;
    }

    /** @return list<string> every permission name */
    public static function all(): array
    {
        $names = [];
        foreach (self::screens() as $key => [, $actions, $extras]) {
            foreach ($actions as $action) {
                $names[] = $key.'.'.$action;
            }
            foreach (array_keys($extras) as $extra) {
                $names[] = $key.'.'.$extra;
            }
        }

        return $names;
    }

    /** The permissions that the old switch module.view or module.manage stood for. */
    public static function fromModule(string $module, string $level): array
    {
        $names = [];
        foreach (self::screens() as $key => [, $actions, $extras, $owner]) {
            if ($owner !== $module) {
                continue;
            }
            foreach ($actions as $action) {
                if ($level === 'manage' || in_array($action, ['view', 'print'], true)) {
                    $names[] = $key.'.'.$action;
                }
            }
            foreach (array_keys($extras) as $extra) {
                // seeing balances, costs and values came with "view"; doing things (deliver, receive ...) with "manage"
                if ($level === 'manage' || in_array($extra, self::SEEING, true)) {
                    $names[] = $key.'.'.$extra;
                }
            }
        }
        // the parts of the dashboard each module showed before
        if ($level === 'view') {
            $names = array_merge($names, array_map(fn ($part) => 'dashboard.'.$part, match ($module) {
                'sales' => ['sales', 'charts', 'lists'],
                'purchases' => ['charts', 'lists'],
                'money' => ['money'],
                'accounts' => ['owed'],
                'inventory' => ['stock', 'lists'],
                'production' => ['lists'],
                default => [],
            }));
        }
        // purchases, payments and reports show suppliers: whoever had them saw every kind
        if (in_array($module, ['purchases', 'money', 'reports'], true)) {
            $names = array_merge($names, ['supplier.internal', 'supplier.external']);
        }

        return $names;
    }

    /**
     * The old switches (sales.view, money.manage ...) still used inside the code: one is on when any
     * permission of its screens is on. The exact screen and action are checked for every request.
     */
    public static function legacy(User $user, string $ability): ?bool
    {
        if (! preg_match('/^([a-z]+)\.(view|manage)$/', $ability, $m) || ! array_key_exists($m[1], config('permissions'))) {
            return null;
        }
        foreach (self::screens() as $key => [, $actions, $extras, $module]) {
            if ($module !== $m[1]) {
                continue;
            }
            foreach (array_merge($actions, array_keys($extras)) as $action) {
                if (($m[2] === 'view' || ! in_array($action, array_merge(['view', 'print'], self::SEEING), true)) && self::has($user, $key.'.'.$action)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @var array<int|string, array<string, int>> permissions of each user, for this request */
    private static array $granted = [];

    /** @var array<string, bool> */
    private static array $urls = [];

    public static function has(?User $user, string $permission): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        $id = $user->getKey();
        self::$granted[$id] ??= array_flip($user->getAllPermissions()->pluck('name')->all());

        return isset(self::$granted[$id][$permission]);
    }

    /**
     * The kinds of supplier the signed-in person may see, or null when they see them all
     * (the Administrator, both permissions, or no one signed in: the system's own work).
     *
     * @return list<string>|null
     */
    public static function supplierKinds(?User $user = null): ?array
    {
        $user ??= auth()->user();
        if (! $user instanceof User || $user->isAdmin()) {
            return null;
        }
        $kinds = array_values(array_filter(array_keys(self::SUPPLIER_KINDS), fn ($kind) => self::has($user, 'supplier.'.$kind)));

        return count($kinds) === count(self::SUPPLIER_KINDS) ? null : $kinds;
    }

    /** Forget what was worked out (a new request, or permissions were changed). */
    public static function forget(): void
    {
        self::$granted = [];
        self::$urls = [];
    }

    // ------------------------------------------------------------------ what a request needs

    /**
     * The permissions a request needs (all of them), or null when the address is open to anyone signed in.
     *
     * @return list<string>|null
     */
    public static function needs(Route $route, Request $request): ?array
    {
        $name = (string) $route->getName();
        $p = fn (string $key) => $route->parameter($key);
        $q = fn (string $key) => $request->query($key) ?? $request->input($key);
        [$base, $verb] = array_pad(explode('.', $name, 2), 2, '');
        $printing = $request->isMethod('GET') && ($request->query('print') || $request->query('pdf') || $request->query('export'));
        $crud = fn (string $screen) => match ($verb) {
            'index', 'show' => [$screen.'.view'],
            'create', 'store' => [$screen.'.create'],
            'edit', 'update' => [$screen.'.edit'],
            'destroy', 'cancel' => [$screen.'.delete'],
            default => [$screen.'.view'],
        };

        $need = match (true) {
            in_array($name, ['logout', 'preferences.calendar', 'preferences.locale', 'login', 'login.store', 'company.logo'], true) => null,
            $name === 'dashboard' => null,
            // everyone may set their own signature; anyone else's is part of managing users
            str_starts_with($name, 'signature.mine') => null,
            // a PDF the person just made of a paper they could open
            str_starts_with($name, 'papers.pdf') => null,
            str_starts_with($name, 'users.signature') => ['user.edit'],

            // accounts of every kind: the kind is in the address
            $base === 'accounts' => $crud(self::accountScreen((string) $p('type'))),
            $name === 'statement' => [self::accountScreen(self::accountType((int) $p('id'))).'.balance'],
            $name === 'statement.print' => [self::accountScreen(self::accountType((int) $p('id'))).'.balance', self::accountScreen(self::accountType((int) $p('id'))).'.print'],
            $name === 'chart' => ['chart.view'],

            // sales and purchases: the kind of paper is in the address, the form, or the paper itself
            $base === 'sales' => match ($verb) {
                'print' => ['sale_'.self::saleType((int) $p('id')).'.print'],
                'delivery' => ['sale_invoice.deliver'],
                'goods' => ['sale_invoice.deliver'],
                'index', 'create', 'store' => $crud('sale_'.self::kind((string) $q('type'), \App\Http\Controllers\Trade\SaleController::TYPES)),
                default => $crud('sale_'.self::saleType((int) $p('id'))),
            },
            $base === 'price-lists' => $crud('price_list'),
            $base === 'purchases' => match ($verb) {
                'receive' => ['purchase_'.self::purchaseType((int) $p('id')).'.receive'],
                'index', 'create', 'store' => $crud('purchase_'.self::kind((string) $q('type'), \App\Http\Controllers\Trade\PurchaseController::TYPES)),
                default => $crud('purchase_'.self::purchaseType((int) $p('id'))),
            },

            // products, stock and manufacturing
            $base === 'items' => $crud($p('type') === 'raw' ? 'raw' : 'product'),
            $base === 'item-categories' => $crud('item_group'),
            $name === 'stock.index' => ['stock.view'],
            $name === 'stock.card' => ['stock_card.view'],
            $name === 'stock.batches' => ['stock_batch.view'],
            $base === 'stock-docs' => $crud('stock_'.$p('type')),
            $base === 'recipes' => $crud('recipe'),
            $name === 'production.materials' => ['materials.view'],
            $name === 'production.report' => ['production_report.view'],
            $base === 'production' => $crud('production'),
            $name === 'lab.form' => ['lab.create'],
            $base === 'lab' => $crud('lab'),

            // money
            $name === 'money.index' => ['money.view'],
            $name === 'money.receipt' => [self::moneyScreen((int) $p('id')).'.print'],
            $name === 'money.receipt-file' => [self::moneyScreen((int) $p('id')).'.view'],
            $name === 'money.destroy' => [self::moneyScreen((int) $p('id')).'.delete'],
            in_array($name, ['money.create', 'money.store'], true) => [match ((string) $p('kind')) {
                'in' => 'money_in', 'out' => 'money_out', 'expense' => 'expense', default => $q('group') === 'exchange' ? 'exchange' : 'transfer',
            }.'.create'],
            $name === 'money.profit' => ['profit.view'],
            in_array($name, ['money.profit.store', 'money.profit.month'], true) => ['profit.create'],
            $name === 'expenses.index' => ['expense.view'],
            $name === 'petty-cash' => ['petty_cash.view'],
            $name === 'capital' => ['capital.view'],
            $name === 'exchange.rates' => ['exchange.view'],
            $name === 'exchange.print' => ['exchange.print'],
            $base === 'exchange' => $crud('exchange'),
            $base === 'dead-cash' => $crud('dead_cash'),
            $base === 'journal' => $crud('journal'),

            // assets
            in_array($name, ['assets.depreciate', 'assets.undo', 'assets.write-off'], true) => ['asset.depreciate'],
            $name === 'assets.dispose' => ['asset.delete'],
            $base === 'assets' => $crud('asset'),

            // human resources
            $base === 'hr' && str_starts_with($verb, 'documents') => match ($verb) {
                'documents.store' => ['hr_document.create'], 'documents.destroy' => ['hr_document.delete'], default => ['hr_document.view'],
            },
            $base === 'hr' => $crud('hr_'.$p('screen')),
            $base === 'attendance' => [$verb === 'store' ? 'attendance.edit' : 'attendance.view'],
            $base === 'payroll' => $crud('payroll'),

            // reports
            in_array($name, ['reports.index', 'reports.enterprise'], true) => self::anyReport($request->user()) ? null : ['report_profit.view'],
            $name === 'reports.parties' => ['report_'.$p('group').'.view'],
            $base === 'reports' => ['report_'.$verb.'.view'],

            // office and setup
            $base === 'documents' => $crud('document'),
            $base === 'lookups' => $crud((string) $p('type')),
            $name === 'company.edit' => ['company.view'],
            $name === 'company.update' => ['company.edit'],
            $base === 'currencies' => $crud('currency'),
            $name === 'rates.daily' => ['rate.create'],
            $base === 'rates' => $crud('rate'),
            $base === 'warehouses' => $crud('warehouse'),
            $base === 'units' => $crud('unit'),
            $base === 'account-types' => $crud('account_type'),
            $base === 'users' => $crud('user'),
            $base === 'roles' => $crud('role'),
            $name === 'permissions' => ['role.view'],
            $name === 'audit.index' => ['audit.view'],
            default => null,
        };

        if ($need === null) {
            return null;
        }
        if ($printing) {
            $screen = explode('.', $need[0])[0];
            $need[] = $screen.'.print';
        }

        return array_values(array_unique($need));
    }

    /** May this user open this address (with this method)? Unknown addresses are left alone. */
    public static function allowsUrl(?User $user, string $url, string $method = 'GET'): bool
    {
        if (! $user || $user->isAdmin()) {
            return true;
        }
        $key = $user->getKey().' '.$method.' '.$url;
        if (array_key_exists($key, self::$urls)) {
            return self::$urls[$key];
        }
        try {
            $request = Request::create($url, $method);
            $request->setUserResolver(fn () => $user);
            $route = Router::getRoutes()->match($request);
            $route->bind($request);
            $need = self::needs($route, $request);
        } catch (\Throwable) {
            return self::$urls[$key] = true;
        }

        return self::$urls[$key] = $need === null || collect($need)->every(fn (string $permission) => self::has($user, $permission));
    }

    // ------------------------------------------------------------------ helpers

    public static function accountScreen(string $type): string
    {
        return match ($type) {
            'expense' => 'expense_category',
            // the accounts the system keeps itself (stock, sales, cost of goods, capital ...)
            'asset', 'equity', '' => 'chart',
            default => $type,
        };
    }

    private static function kind(string $type, array $types): string
    {
        return in_array($type, $types, true) ? $type : 'invoice';
    }

    private static function accountType(int $id): string
    {
        static $types = [];

        return $types[$id] ??= (string) Account::whereKey($id)->join('account_types', 'account_types.id', '=', 'accounts.account_type_id')->value('account_types.key');
    }

    private static function saleType(int $id): string
    {
        static $types = [];

        return $types[$id] ??= (string) (Sale::whereKey($id)->value('type') ?? 'invoice');
    }

    private static function purchaseType(int $id): string
    {
        static $types = [];

        return $types[$id] ??= (string) (Purchase::whereKey($id)->value('type') ?? 'invoice');
    }

    /** A money entry belongs to the expenses screen or to the money screen. */
    private static function moneyScreen(int $id): string
    {
        static $types = [];

        return ($types[$id] ??= (string) JournalEntry::withoutGlobalScope('supplier_kind')->whereKey($id)->value('type')) === 'expense' ? 'expense' : 'money';
    }

    private static function anyReport(?User $user): bool
    {
        foreach (array_keys(self::screens()) as $key) {
            if (str_starts_with($key, 'report_') && self::has($user, $key.'.view')) {
                return true;
            }
        }

        return false;
    }
}
