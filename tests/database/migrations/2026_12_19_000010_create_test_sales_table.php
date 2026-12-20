<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The rows of the report the tests use (Fixtures\SalesReport). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_sales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organisation_id');
            $table->string('buyer')->nullable();
            $table->string('kind');
            $table->string('status');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_sales');
    }
};
