<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('accounting_sent_at')->nullable()->after('flags');
            $table->text('accounting_error')->nullable()->after('accounting_sent_at');
        });
        DB::table('params')->where('key', 'DATEV_MAIL_OUTGOING')->update(['key' => 'ACCOUNTING_MAIL']);
    }
    public function down(): void {
        DB::table('params')->where('key', 'ACCOUNTING_MAIL')->update(['key' => 'DATEV_MAIL_OUTGOING']);
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['accounting_sent_at', 'accounting_error']);
        });
    }
};
