<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('translation_batches', function (Blueprint $table) {
            $table->id();
            $table->string('source_locale', 16);
            $table->json('target_locales');
            $table->boolean('include_existing')->default(false);
            $table->boolean('auto_apply')->default(false);
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('total_items')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('translation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('translation_batches')->cascadeOnDelete();
            $table->foreignId('image_id')->constrained('images')->cascadeOnDelete();
            $table->string('target_locale', 16);
            $table->string('source_locale', 16);
            $table->text('source_headline')->nullable();
            $table->mediumText('source_description')->nullable();
            $table->text('translated_headline')->nullable();
            $table->mediumText('translated_description')->nullable();
            $table->string('status', 32)->default('pending');
            $table->text('error')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('translated_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->unique(['batch_id', 'image_id', 'target_locale'], 'translation_items_batch_image_locale_unique');
            $table->index(['batch_id', 'status'], 'translation_items_batch_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_items');
        Schema::dropIfExists('translation_batches');
    }
};
