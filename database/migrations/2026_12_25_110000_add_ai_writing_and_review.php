<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);      // openai | gemini
            $table->text('api_key');             // encrypted
            $table->string('model', 120);
            $table->json('models');              // models this key can use, read from the provider
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['workspace_id', 'provider']);
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->json('content')->nullable();  // meta_title, meta_description, sections
            $table->json('issues')->nullable();   // what the rule check found in content
            $table->unsignedInteger('words')->default(0);
            $table->unsignedTinyInteger('similarity')->default(0); // % shared with the closest other page
            $table->unsignedInteger('revision')->default(0);       // rises each time content changes
            $table->unsignedInteger('type_version')->nullable();   // page type version it was written with
            $table->string('ai_model', 140)->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->string('error', 500)->nullable();
            $table->string('reject_reason', 1000)->nullable();
            $table->timestamp('written_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
        });

        Schema::create('page_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->json('content');
            $table->string('source', 20);        // ai | person | restore
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['page_id', 'revision']);
        });

        Schema::create('page_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_comments');
        Schema::dropIfExists('page_versions');
        Schema::table('pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['content', 'issues', 'words', 'similarity', 'revision', 'type_version', 'ai_model', 'tokens_in', 'tokens_out', 'error', 'reject_reason', 'written_at', 'reviewed_at']);
        });
        Schema::dropIfExists('ai_connections');
    }
};
