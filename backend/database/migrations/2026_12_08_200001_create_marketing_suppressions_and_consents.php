<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

return new class extends Migration {
    public function up(): void {
        Schema::create('marketing_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('target', 16);
            $table->string('value')->nullable();
            $table->unsignedInteger('company_id')->nullable();
            $table->unsignedInteger('marketing_prospect_id')->nullable();
            $table->unsignedInteger('file_id')->nullable();
            $table->string('reason', 32);
            $table->string('scope', 16)->default('all');
            $table->date('effective_at');
            $table->date('expires_at')->nullable();
            $table->text('reference')->nullable();
            $table->unsignedInteger('created_by_id')->nullable();
            $table->dateTime('deactivated_at')->nullable();
            $table->unsignedInteger('deactivated_by_id')->nullable();
            $table->text('deactivation_reason')->nullable();
            $table->timestamps();
            $table->index(['target', 'value']);
            $table->foreign('company_id')->references('id')->on('companies')->nullOnDelete();
            $table->foreign('marketing_prospect_id')->references('id')->on('marketing_prospects')->nullOnDelete();
            $table->foreign('file_id')->references('id')->on('files')->nullOnDelete();
            $table->foreign('created_by_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('deactivated_by_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('marketing_suppression_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketing_suppression_id')->constrained('marketing_suppressions')->cascadeOnDelete();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('action', 16);
            $table->json('changes')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('marketing_consents', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->unsignedInteger('company_contact_id')->nullable();
            $table->unsignedInteger('marketing_prospect_id')->nullable();
            $table->string('granted_by');
            $table->date('granted_at');
            $table->string('method', 32);
            $table->text('notes')->nullable();
            $table->unsignedInteger('recorded_by_id')->nullable();
            $table->date('revoked_at')->nullable();
            $table->unsignedInteger('revoked_by_id')->nullable();
            $table->timestamps();
            $table->foreign('company_contact_id')->references('id')->on('company_contacts')->nullOnDelete();
            $table->foreign('marketing_prospect_id')->references('id')->on('marketing_prospects')->nullOnDelete();
            $table->foreign('recorded_by_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('revoked_by_id')->references('id')->on('users')->nullOnDelete();
        });

        DB::statement("ALTER TABLE marketing_prospect_activities MODIFY status ENUM('pending','completed','skipped','overdue','failed','blocked') NOT NULL DEFAULT 'pending'");

        Role::firstOrCreate(['name' => 'management'], ['description' => 'Managing directors. Can lift marketing suppressions based on cease-and-desist declarations.']);
    }
    public function down(): void {
        DB::table('marketing_prospect_activities')->where('status', 'blocked')->update(['status' => 'skipped']);
        DB::statement("ALTER TABLE marketing_prospect_activities MODIFY status ENUM('pending','completed','skipped','overdue','failed') NOT NULL DEFAULT 'pending'");
        Schema::dropIfExists('marketing_consents');
        Schema::dropIfExists('marketing_suppression_logs');
        Schema::dropIfExists('marketing_suppressions');
    }
};
