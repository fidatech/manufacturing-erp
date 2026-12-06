<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\CrudController;
use App\Models\Account;
use App\Models\AccountType;
use App\Models\Currency;
use App\Services\Ledger;
use App\Support\Num;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Customers, suppliers, banks, sarafis, shareholders, employees, warehouse managers,
 * cash boxes, loans, income and expense names: all are accounts of a kind.
 * The address /accounts/{type} decides which kind this screen shows.
 */
class AccountController extends CrudController
{
    protected string $model = Account::class;

    protected string $route = 'accounts';

    protected string $permission = 'accounts';

    protected string $title = 'Accounts';

    protected string $singular = 'Account';

    protected array $search = ['name', 'code', 'party_code', 'phone', 'company'];

    protected array $with = ['currency', 'type'];

    private ?AccountType $type = null;

    private ?array $balances = null;

    /** Screen titles and icons of the kinds that come with the system. */
    private const SCREENS = [
        'customer' => ['Customers', 'Customer', 'user-group'],
        'supplier' => ['Suppliers', 'Supplier', 'truck-field'],
        'bank' => ['Banks', 'Bank Account', 'building-columns'],
        'sarafi' => ['Sarafi', 'Sarafi', 'money-bill-transfer'],
        'cash' => ['Cash Boxes', 'Cash Box', 'vault'],
        'shareholder' => ['Shareholders', 'Shareholder', 'handshake'],
        'employee' => ['Employees', 'Employee', 'id-badge'],
        'warehouse_manager' => ['Warehouse Managers', 'Warehouse Manager', 'user-tie'],
        'liability' => ['Loans & Liabilities', 'Loan / Liability', 'hand-holding-dollar'],
        'expense' => ['Expense Categories', 'Expense Category', 'receipt'],
        'income' => ['Income Categories', 'Income Category', 'sack-dollar'],
    ];

    protected function type(): AccountType
    {
        if ($this->type === null) {
            $this->type = AccountType::where('key', request()->route('type'))->where('is_system', false)->firstOrFail();
            [$this->title, $this->singular, $this->icon] = self::SCREENS[$this->type->key] ?? [$this->type->name, $this->type->name, 'folder'];
            if ($this->type->key === 'employee') {
                $this->permission = 'hr';
            }
        }

        return $this->type;
    }

    public function callAction($method, $parameters)
    {
        // nothing is remembered from an earlier request handled by this same object
        $this->type = null;
        $this->balances = null;
        $this->saved = [];
        $this->permission = 'accounts';
        $this->type();

        return parent::callAction($method, $parameters);
    }

    protected function routeParams(): array
    {
        return ['type' => $this->type()->key];
    }

    protected function query(Request $request): Builder
    {
        $currency = (int) $request->query('currency');
        $side = $request->query('side');

        return Account::query()->where('account_type_id', $this->type()->id)->whereNull('system_key')
            ->when($currency > 0, fn (Builder $query) => $query->where('currency_id', $currency))
            ->when(in_array($request->query('active'), ['yes', 'no'], true), fn (Builder $query) => $query->where('is_active', $request->query('active') === 'yes'))
            ->when($this->type()->key === 'supplier' && array_key_exists((string) $request->query('kind'), \App\Support\Access::SUPPLIER_KINDS), fn (Builder $query) => $query->where('supplier_kind', (string) $request->query('kind')))
            ->when($this->type()->key === 'customer' && $request->filled('category'), fn (Builder $query) => $query->where('meta->category', (string) $request->query('category')))
            // debit = the balance is on the debit side (they owe us, we have it); credit = the other way round
            ->when(in_array($side, ['debit', 'credit'], true), fn (Builder $query) => $query->whereIn('id', function ($lines) use ($side) {
                $lines->from('journal_lines')->select('account_id')->where('is_void', false)->groupBy('account_id')
                    ->havingRaw('SUM(debit) - SUM(credit) '.($side === 'debit' ? '> 0' : '< 0'));
            }));
    }

    protected function filters(Request $request): array
    {
        $sides = self::sides($this->type());

        $filters = [
            ['name' => 'currency', 'label' => __('All currencies'), 'value' => (string) $request->query('currency'),
                'options' => Currency::orderBy('code')->pluck('code', 'id')->all()],
            ['name' => 'side', 'label' => __('Debit and credit'), 'value' => (string) $request->query('side'),
                'options' => ['debit' => __('Debit').' · '.$sides['debit'], 'credit' => __('Credit').' · '.$sides['credit']]],
            ['name' => 'active', 'label' => __('Active and not active'), 'value' => (string) $request->query('active'), 'options' => ['yes' => __('Active'), 'no' => __('Not active')]],
        ];
        if ($this->type()->key === 'supplier' && \App\Support\Access::supplierKinds() === null) {
            $filters[] = ['name' => 'kind', 'label' => __('Internal and external'), 'value' => (string) $request->query('kind'), 'options' => array_map(fn ($label) => __($label), \App\Support\Access::SUPPLIER_KINDS)];
        }
        if ($this->type()->key === 'customer') {
            $filters[] = ['name' => 'category', 'label' => __('All categories'), 'value' => (string) $request->query('category'), 'options' => \App\Models\Lookup::options('customer_category')];
        }

        return $filters;
    }

    protected function fields(?Model $record): array
    {
        $type = $this->type();
        $used = $record && $record->lines()->exists();
        $nameLabel = in_array($type->key, ['expense', 'income', 'cash', 'bank'], true) ? 'Name' : 'Full name';
        $prefix = \App\Support\PartyCodes::PREFIXES[$type->key] ?? null;
        $hasCompany = $type->is_party && ! in_array($type->key, ['employee', 'warehouse_manager'], true);

        $currencies = Currency::where('is_active', true)->orderByDesc('is_base')->orderBy('code')->pluck('code', 'id')->all();
        $withOpening = ! in_array($type->nature, ['income', 'expense'], true);
        $details = ['section' => in_array($type->key, ['employee', 'warehouse_manager'], true) ? 'Personal details' : 'Details'];

        // a 12-column grid: customer = name | code, phone | company, address | category
        $fields = [['name' => 'name', 'label' => $nameLabel, 'rules' => ['required', 'string', 'max:255'], 'col' => $prefix ? 8 : ($type->is_party ? 6 : ($type->key === 'bank' ? 4 : ($record ? 8 : 12)))] + $details];
        if ($prefix) {
            $fields[] = ['name' => 'party_code', 'label' => 'Customer code', 'rules' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\/_.-]+$/'], 'col' => 4,
                'placeholder' => __('Automatic: :code', ['code' => $record?->party_code ?: \App\Support\PartyCodes::next($prefix)]),
                'title' => __('Leave empty for the next code.')];
        }
        if ($type->key === 'supplier') {
            $kinds = array_map(fn ($label) => __($label), \App\Support\Access::SUPPLIER_KINDS);
            if (($allowed = \App\Support\Access::supplierKinds()) !== null) {
                $kinds = array_intersect_key($kinds, array_flip($allowed));
            }
            $fields[] = ['name' => 'supplier_kind', 'label' => 'Supplier type', 'type' => 'select', 'options' => $kinds,
                'default' => count($kinds) === 1 ? array_key_first($kinds) : null,
                'rules' => ['nullable', 'in:'.implode(',', array_keys($kinds))], 'col' => 6] + $details;
        }
        if ($type->is_party) {
            // an employee: name | phone | address, then father name | gender | tazkira
            $three = $type->key === 'employee';
            if ($three) {
                $fields[0]['col'] = 4;
            }
            $fields[] = ['name' => 'phone', 'label' => 'Phone', 'rules' => ['nullable', 'string', 'max:50'], 'col' => $prefix || $three ? 4 : 6, 'placeholder' => '07xx xxx xxx'];
            if ($hasCompany) {
                $fields[] = ['name' => 'company', 'label' => 'Company name', 'rules' => ['nullable', 'string', 'max:255'], 'col' => $prefix ? 8 : 6];
            }
            $fields[] = ['name' => 'address', 'label' => 'Address', 'rules' => ['nullable', 'string', 'max:255'], 'col' => match (true) { $prefix !== null => 8, $three => 4, $type->key === 'supplier' => 12, $hasCompany => 6, default => 12 }];
        }

        foreach (self::extraFields($type->key) as $field) {
            $fields[] = $field + ['meta' => true];
        }

        if ($record) {
            $fields[] = ['name' => 'currency_id', 'label' => 'Currency of this account', 'type' => 'select', 'readonly' => $used, 'options' => $currencies,
                'rules' => ['required', 'exists:currencies,id'], 'col' => 4,
                'help' => $used ? 'The currency cannot change after the first transaction.' : null];
        } else {
            // a new account: tick every currency it works in; one account is made for each
            $fields[] = ['name' => 'currencies', 'label' => 'Currencies', 'type' => 'currencies', 'virtual' => true, 'col' => 12, 'options' => $currencies,
                'section' => $withOpening ? 'Currencies and opening balance' : 'Currencies',
                'section_help' => $withOpening
                    ? 'Tick each currency this account works in; a separate account is made for each. The opening balance is optional.'
                    : 'Tick each currency this account works in; a separate account is made for each.',
                'sides' => $withOpening ? self::sides($type) : null, 'side' => self::defaultSide($type),
                'default' => Currency::where('is_base', true)->value('id'), 'rules' => ['nullable', 'array']];
            $fields[] = ['name' => 'currency_id', 'label' => 'Currency', 'hidden' => true, 'rules' => ['required', 'exists:currencies,id']];
        }

        $fields[] = ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'rows' => 2, 'rules' => ['nullable', 'string', 'max:2000'], 'col' => 12,
            'section' => 'Notes', 'placeholder' => 'Anything worth remembering about this account'];
        $fields[] = ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => true, 'place' => 'footer',
            'help' => 'Switch off to stop using it. It disappears from pick lists, but its history stays.'];

        if (! $record && $withOpening) {
            // filled in for each ticked currency by store()
            $fields[] = ['name' => 'opening_amount', 'label' => 'Opening balance', 'hidden' => true, 'virtual' => true, 'rules' => ['nullable', 'numeric', 'min:0']];
            $fields[] = ['name' => 'opening_side', 'label' => 'Opening balance is', 'hidden' => true, 'virtual' => true, 'rules' => ['nullable', 'in:debit,credit']];
        }

        return $fields;
    }

    /** What an opening balance can mean, by kind of account. */
    public static function sides(AccountType $type): array
    {
        if ($type->is_money) {
            return ['debit' => __('We have it'), 'credit' => __('We owe it')];
        }
        if ($type->key === 'shareholder') {
            return ['credit' => __('Capital (payable to them)'), 'debit' => __('Receivable (they owe us)')];
        }

        return ['debit' => __('Receivable (they owe us)'), 'credit' => __('Payable (we owe them)')];
    }

    /** The usual meaning: suppliers, employees, loans and owners are owed by us; everyone else owes us. */
    public static function defaultSide(AccountType $type): string
    {
        return in_array($type->nature, ['liability', 'equity'], true) ? 'credit' : 'debit';
    }

    /** Extra boxes a kind of account needs. They are kept in the "meta" column. */
    private static function extraFields(string $key): array
    {
        return match ($key) {
            'customer' => [
                ['name' => 'category', 'label' => 'Customer category', 'type' => 'select', 'options' => \App\Models\Lookup::options('customer_category'), 'rules' => ['nullable', 'string', 'max:150'], 'col' => 4,
                    'quick' => ['accounts', 'New customer category', 'lookups.create', ['type' => 'customer_category']]],
            ],
            'bank' => [
                ['name' => 'bank_name', 'label' => 'Bank', 'rules' => ['nullable', 'string', 'max:150'], 'col' => 4, 'placeholder' => 'e.g. Azizi Bank'],
                ['name' => 'account_number', 'label' => 'Account number', 'rules' => ['nullable', 'string', 'max:100'], 'col' => 4],
            ],
            'employee' => [
                ['name' => 'father_name', 'label' => 'Father name', 'rules' => ['nullable', 'string', 'max:150'], 'col' => 4],
                ['name' => 'gender', 'label' => 'Gender', 'type' => 'select', 'options' => ['male' => __('Male'), 'female' => __('Female')], 'rules' => ['nullable', 'in:male,female'], 'col' => 4],
                ['name' => 'id_number', 'label' => 'Tazkira number', 'rules' => ['nullable', 'string', 'max:100'], 'col' => 4],
                ['name' => 'department', 'label' => 'Department', 'type' => 'select', 'options' => \App\Models\Lookup::options('department'), 'rules' => ['nullable', 'string', 'max:150'], 'col' => 4,
                    'section' => 'Job and salary', 'quick' => ['hr', 'New department', 'lookups.create', ['type' => 'department']]],
                ['name' => 'job_title', 'label' => 'Designation', 'type' => 'select', 'options' => \App\Models\Lookup::designations(), 'rules' => ['nullable', 'string', 'max:150'], 'col' => 4,
                    'section' => 'Job and salary', 'quick' => ['hr', 'New designation', 'lookups.create', ['type' => 'designation']]],
                ['name' => 'join_date', 'label' => 'Started work on', 'type' => 'date', 'rules' => ['nullable', 'date'], 'col' => 4, 'section' => 'Job and salary'],
                ['name' => 'salary', 'label' => 'Monthly salary', 'type' => 'decimal', 'rules' => ['nullable', 'numeric', 'min:0'], 'col' => 4, 'section' => 'Job and salary',
                    'placeholder' => 'In the currency of the account'],
                ['name' => 'salary_tax', 'label' => 'Monthly salary tax', 'type' => 'decimal', 'rules' => ['nullable', 'numeric', 'min:0'], 'col' => 4, 'section' => 'Job and salary'],
                ['name' => 'tax_number', 'label' => 'Tax number (TIN)', 'rules' => ['nullable', 'string', 'max:100'], 'col' => 4, 'section' => 'Job and salary'],
            ],
            'shareholder' => [
                ['name' => 'share_percent', 'label' => 'Share of the company (%)', 'type' => 'decimal', 'rules' => ['nullable', 'numeric', 'min:0', 'max:100'], 'col' => 4],
            ],
            default => [],
        };
    }

    /**
     * A new account is saved once for every ticked currency, each with its own
     * optional opening balance. All of them are saved together or not at all.
     */
    public function store(Request $request): \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
    {
        if (! $request->has('currencies')) {
            return parent::store($request);
        }
        \Illuminate\Support\Facades\Gate::authorize($this->permission.'.manage');

        $ticked = [];
        foreach ((array) $request->input('currencies') as $currencyId => $row) {
            if (! empty($row['on'])) {
                $ticked[(int) $currencyId] = ['opening' => $row['opening'] ?? null, 'side' => $row['side'] ?? null];
            }
        }
        if (! $ticked) {
            throw \Illuminate\Validation\ValidationException::withMessages(['currencies' => __('Tick at least one currency.')]);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $ticked) {
            // each currency has its own balance and its own meaning: receivable in one, payable in another
            foreach ($ticked as $currencyId => $row) {
                $request->merge(['currency_id' => $currencyId, 'opening_amount' => $row['opening'], 'opening_side' => $row['side']]);
                $this->save($request, null);
            }
        });

        if ($answer = $this->quickAnswer($request)) {
            return $answer;
        }

        return redirect()->route($this->route.'.index', $this->routeParams())->with('success', count($ticked) > 1
            ? __(':count accounts saved, one for each currency.', ['count' => count($ticked)])
            : __(':name saved.', ['name' => __($this->singular)]));
    }

    protected function columns(): array
    {
        $type = $this->type();
        $columns = isset(\App\Support\PartyCodes::PREFIXES[$type->key]) ? ['Customer code' => fn (Account $a) => $a->party_code] : [];
        $columns += [
            'Code' => fn (Account $a) => $a->code,
            'Name' => fn (Account $a) => $a->name.($a->company ? ' · '.$a->company : ''),
            'Currency' => fn (Account $a) => $a->currency->code,
        ];

        if ($type->is_party) {
            $columns['Phone'] = fn (Account $a) => $a->phone;
        }
        if ($type->key === 'supplier') {
            $columns['Supplier type'] = fn (Account $a) => __(\App\Support\Access::SUPPLIER_KINDS[$a->supplier_kind ?? 'internal'] ?? '');
        }
        if ($type->key === 'customer') {
            $columns['Category'] = fn (Account $a) => $a->metaValue('category');
        }
        if ($type->key === 'employee') {
            $columns['Department'] = fn (Account $a) => $a->metaValue('department');
            $columns['Designation'] = fn (Account $a) => $a->metaValue('job_title');
            $columns['Monthly salary'] = fn (Account $a) => $a->metaValue('salary') ? money($a->metaValue('salary'), $a->currency->code) : '';
        }
        $columns['Balance'] = fn (Account $a) => $a->balanceHtml($this->balanceOf($a));
        $columns['Active'] = fn (Account $a) => $a->is_active ? __('Yes') : __('No');

        return $columns;
    }

    protected function columnAccess(): array
    {
        $screen = \App\Support\Access::accountScreen($this->type()->key);

        return ['Balance' => $screen.'.balance', 'Monthly salary' => 'employee.salary'];
    }

    private function balanceOf(Account $account): string
    {
        $this->balances ??= Ledger::balances();

        return $this->balances[$account->id]['own'] ?? '0.00';
    }

    protected function rowLinks(Model $record): array
    {
        return [['label' => __('Statement'), 'url' => route('statement', ['id' => $record->id])]];
    }

    protected function beforeSave(array $data, ?Model $record, Request $request): array
    {
        if (! $record) {
            $data['account_type_id'] = $this->type()->id;
        }

        if (array_key_exists('party_code', $data)) {
            $data['party_code'] = \App\Support\PartyCodes::clean($data['party_code']);
            // several currencies ticked at once are one customer: they all get the code given to the first
            if ($data['party_code'] === null && ! $record && ($first = $this->saved[0] ?? null)) {
                $data['party_code'] = $first->party_code;
            }
            $check = $record ? (clone $record)->fill(['name' => $data['name'] ?? $record->name]) : new Account(['name' => $data['name'] ?? '', 'account_type_id' => $this->type()->id]);
            if ($data['party_code'] !== null && \App\Support\PartyCodes::usedByAnother($data['party_code'], $check)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['party_code' => __('This code belongs to another customer.')]);
            }
            $this->oldPartyCode = $record?->party_code;
        }

        return $data;
    }

    private ?string $oldPartyCode = null;

    protected function afterSave(Model $record, array $virtual, Request $request, bool $created): void
    {
        // a changed customer code changes in the customer's other currencies too
        if (! $created && $this->oldPartyCode && $record->party_code && $this->oldPartyCode !== $record->party_code) {
            Account::where('account_type_id', $record->account_type_id)->where('party_code', $this->oldPartyCode)->whereKeyNot($record->id)
                ->get()->filter(fn (Account $other) => \App\Support\AccountCodes::holder($other->name) === \App\Support\AccountCodes::holder($record->name))
                ->each(fn (Account $other) => $other->update(['party_code' => $record->party_code]));
        }

        $amount = Num::money($virtual['opening_amount'] ?? 0);
        if (! $created || ! Num::isPositive($amount)) {
            return;
        }

        $side = ($virtual['opening_side'] ?? null) ?: self::defaultSide($this->type());
        $base = \App\Services\Rates::toBase($amount, $record->currency_id, today_iso());
        Ledger::post('opening', today_iso(), __('Opening balance').': '.$record->name, [
            ['account' => $record, $side => $amount, 'base' => $base],
            ['account' => Account::system('opening'), ($side === 'debit' ? 'credit' : 'debit') => $base],
        ], $record);
    }

    protected function deleteProblem(Model $record): ?string
    {
        return $record->lines()->exists() ? __('This account already has transactions. Switch it off instead of deleting it.') : null;
    }
}
