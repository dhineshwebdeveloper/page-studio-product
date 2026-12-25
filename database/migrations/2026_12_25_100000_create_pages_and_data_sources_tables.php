<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->foreignId('page_type_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('kind', 20);          // sheet | csv
            $table->string('sheet_id', 128)->nullable();
            $table->string('sheet_gid', 20)->nullable();
            $table->json('mapping');             // field key => column name
            $table->json('last_result')->nullable(); // counts and skipped rows of the last import
            $table->string('last_error', 500)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One data row = one page. The row's values and the written text live together.
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->foreignId('page_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('data_source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('url_path');
            $table->string('title');
            $table->json('values');              // field key => text, or a list for list fields
            $table->json('problems');            // why the row cannot be written yet; empty = ready
            $table->string('status', 20)->default('waiting');
            $table->boolean('data_changed')->default(false); // data edited after the text was written
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'url_path']); // two pages can never share an address
            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pages');
        Schema::dropIfExists('data_sources');
    }
};
