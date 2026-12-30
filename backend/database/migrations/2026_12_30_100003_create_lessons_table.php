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
        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('type', 20);
            $table->longText('content')->nullable();
            $table->string('video_url', 2048)->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedInteger('position');
            $table->boolean('is_preview')->default(false);
            $table->timestamps();

            // Not unique: swapping two lessons would break the rule halfway through.
            $table->index(['section_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lessons');
    }
};
