<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The columns each person chose for a report (none saved: the report's own). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('report_preferences')) {
            return;
        }
        Schema::create('report_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('report', 64);
            $table->json('columns');
            $table->timestamps();
            $table->unique(['user_id', 'report']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_preferences');
    }
};
