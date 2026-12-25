<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('name', 120);
            $table->string('kind', 20);              // wordpress | webhook
            $table->string('url');
            $table->string('username', 100)->nullable();
            $table->text('secret');                  // encrypted: application password or signing secret
            $table->boolean('is_default')->default(false);
            $table->string('last_error', 500)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete(); // where it was published
            $table->string('remote_id', 100)->nullable();
            $table->string('live_url', 500)->nullable();
            $table->unsignedInteger('live_revision')->nullable(); // text version that visitors see; null = not online
            $table->timestamp('published_at')->nullable();
            $table->string('publish_error', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('site_id');
            $table->dropColumn(['remote_id', 'live_url', 'live_revision', 'published_at', 'publish_error']);
        });
        Schema::dropIfExists('sites');
    }
};
