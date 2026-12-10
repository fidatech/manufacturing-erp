<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Three kinds of lab test (lab_tests.subject): product = final product, semi = semi-final product,
 * raw = raw material. A semi-final test says at which stage it was taken (stage).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lab_tests', function (Blueprint $table) {
            $table->string('stage', 150)->nullable()->after('batch_no');
            $table->index(['subject', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('lab_tests', function (Blueprint $table) {
            $table->dropIndex(['subject', 'date']);
            $table->dropColumn('stage');
        });
    }
};
