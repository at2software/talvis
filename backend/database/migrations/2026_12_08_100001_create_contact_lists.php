<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('contact_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('rules')->nullable();
            $table->boolean('per_company')->default(false);
            $table->unsignedInteger('created_by_id')->nullable();
            $table->timestamps();
            $table->foreign('created_by_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('contact_list_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_list_id')->constrained('contact_lists')->cascadeOnDelete();
            $table->unsignedInteger('company_id');
            $table->unsignedInteger('company_contact_id')->nullable();
            $table->boolean('is_excluded')->default(false);
            $table->timestamps();
            $table->index(['contact_list_id', 'company_id']);
            $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $table->foreign('company_contact_id')->references('id')->on('company_contacts')->cascadeOnDelete();
        });
    }
    public function down(): void {
        Schema::dropIfExists('contact_list_members');
        Schema::dropIfExists('contact_lists');
    }
};
