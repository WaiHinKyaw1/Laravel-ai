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
        Schema::create('video_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('url')->nullable();
            $table->string('type'); // dubbing, smart_tools, ai_studio, etc.
            $table->string('status')->default('pending');
            $table->json('input_params')->nullable(); // AI prompts များ သို့မဟုတ် settings များ
            $table->string('output_path')->nullable();
            $table->text('error_log')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('video_jobs');
    }
};
