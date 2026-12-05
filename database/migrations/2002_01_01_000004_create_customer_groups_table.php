<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('customers.database.tables.groups', 'customer_groups'), function (Blueprint $table): void {
            $table->uuid('id')->primary();

            $table->nullableUuidMorphs('owner');

            $table->string('name');
            $table->text('description')->nullable();

            $table->unsignedBigInteger('spending_limit')->nullable();

            $table->boolean('is_active')->default(true);
            $table->boolean('requires_approval')->default(true);
            $table->timestampTz('deactivated_at')->nullable();

            $table->jsonb('settings')->nullable();
            $table->jsonb('metadata')->nullable();

            $table->timestampsTz();

            $table->index('is_active');
        });
    }
};
