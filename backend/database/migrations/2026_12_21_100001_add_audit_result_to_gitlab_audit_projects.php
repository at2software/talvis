<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('gitlab_audit_projects', function (Blueprint $table) {
            $table->string('last_result')->nullable();
            $table->json('last_failed_jobs')->nullable();
        });
    }
    public function down(): void {
        Schema::table('gitlab_audit_projects', function (Blueprint $table) {
            $table->dropColumn(['last_result', 'last_failed_jobs']);
        });
    }
};
