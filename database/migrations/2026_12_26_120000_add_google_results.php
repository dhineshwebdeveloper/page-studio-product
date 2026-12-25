<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('client_email')->nullable();   // Search Console: a Google service account
            $table->text('private_key')->nullable();      // encrypted
            $table->json('properties')->nullable();       // Search Console properties this account may read
            $table->string('property')->nullable();       // the one we read
            $table->text('speed_key')->nullable();        // encrypted PageSpeed Insights key
            $table->timestamp('synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('pages', function (Blueprint $table) {
            // Google Search, last 28 days. Null until the first update.
            $table->unsignedInteger('clicks')->nullable();
            $table->unsignedInteger('impressions')->nullable();
            $table->decimal('position', 6, 1)->nullable();
            $table->json('queries')->nullable();
            // PageSpeed, on a phone.
            $table->unsignedTinyInteger('speed_score')->nullable();
            $table->json('speed')->nullable();
            $table->string('speed_error', 500)->nullable();
            $table->timestamp('speed_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn(['clicks', 'impressions', 'position', 'queries', 'speed_score', 'speed', 'speed_error', 'speed_checked_at']));
        Schema::dropIfExists('google_connections');
    }
};
