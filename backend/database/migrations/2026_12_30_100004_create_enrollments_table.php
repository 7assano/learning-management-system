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
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->index()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestamp('enrolled_at');

            // The first time the student completed the course. Never cleared.
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            // Cancelling keeps the row, so coming back uses it again.
            $table->unique(['user_id', 'course_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
