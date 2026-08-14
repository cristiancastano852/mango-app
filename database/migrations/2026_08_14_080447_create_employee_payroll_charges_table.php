<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('employee_payroll_charges', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_uuid')->unique();
            $table->uuid('submission_uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('category');
            $table->decimal('amount', 12, 2);
            $table->string('description')->nullable();
            $table->date('business_date');
            $table->timestamp('occurred_at');
            $table->string('source')->default('Kiosk');
            $table->string('status')->default('Active');
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->index(
                ['company_id', 'employee_id', 'status', 'business_date'],
                'payroll_charges_tenant_employee_status_date_idx',
            );
            $table->index(
                ['company_id', 'status', 'business_date'],
                'payroll_charges_tenant_status_date_idx',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employee_payroll_charges');
    }
};
