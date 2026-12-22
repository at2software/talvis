<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('invoices', function (Blueprint $table) {
            $table->date('service_from')->nullable()->after('due_at');
            $table->date('service_to')->nullable()->after('service_from');
            $table->string('vat_category', 2)->nullable()->after('vat_validation')->comment('EN 16931 VAT category at the time of issue');
        });
    }
    public function down(): void {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['service_from', 'service_to', 'vat_category']);
        });
    }
};
