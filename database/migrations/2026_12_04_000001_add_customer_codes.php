<?php

use App\Models\Account;
use App\Support\PartyCodes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customer codes such as CUS001: typed by the user or given by the system. Customers made before get one, oldest first. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('party_code', 30)->nullable()->after('code')->index();
        });

        $types = \App\Models\AccountType::whereIn('key', array_keys(PartyCodes::PREFIXES))->pluck('id');
        Account::whereIn('account_type_id', $types)->whereNull('system_key')->orderBy('id')->each(function (Account $account) {
            $account->party_code = PartyCodes::for($account);
            $account->saveQuietly();
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropIndex(['party_code']);
            $table->dropColumn('party_code');
        });
    }
};
