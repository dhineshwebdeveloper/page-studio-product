<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every page of the website as the last check saw it.
        Schema::create('seo_pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('page_id')->nullable()->constrained()->nullOnDelete();
            $t->char('hash', 40);
            $t->string('url', 500);
            $t->string('title', 500)->default('');
            $t->unsignedInteger('words')->default(0);
            $t->unsignedInteger('links_in')->default(0);
            $t->unsignedInteger('links_out')->default(0);
            $t->unsignedSmallInteger('depth')->nullable();
            $t->unsignedInteger('ms')->default(0);
            $t->boolean('indexable')->default(true);
            $t->json('schema_types')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'hash']);
        });
        // Search Console, whole website: one row per page and per page with search, last 28 days against the 28 before.
        Schema::create('search_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 10); // page, term
            $t->char('hash', 40); // of the address
            $t->string('url', 500);
            $t->string('term', 200)->nullable();
            $t->unsignedInteger('clicks');
            $t->unsignedInteger('impressions');
            $t->decimal('position', 6, 1);
            $t->unsignedInteger('prev_clicks')->nullable();
            $t->unsignedInteger('prev_impressions')->nullable();
            $t->decimal('prev_position', 6, 1)->nullable();
            $t->index(['workspace_id', 'kind', 'impressions']);
        });
        Schema::create('search_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('clicks');
            $t->unsignedInteger('impressions');
            $t->decimal('position', 6, 1);
            $t->unique(['workspace_id', 'day']);
        });
        // Searches that Semrush or Ahrefs know, for the own website and for competitors.
        Schema::create('tool_keywords', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('tool', 20);
            $t->string('domain', 200);
            $t->boolean('own');
            $t->string('term', 200);
            $t->unsignedSmallInteger('position');
            $t->unsignedSmallInteger('prev_position')->nullable();
            $t->unsignedInteger('volume');
            $t->string('url', 500);
            $t->index(['workspace_id', 'own', 'term']);
        });
        Schema::create('tracked_keywords', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('term', 200);
            $t->decimal('position', 6, 1)->nullable();
            $t->string('source', 20)->nullable();
            $t->string('url', 500)->nullable();
            $t->json('history')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'term']);
        });
        Schema::create('seo_ideas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('title', 200);
            $t->string('action', 10); // new, improve
            $t->string('url', 500)->nullable();
            $t->string('status', 10)->default('open'); // open, done, dismissed
            $t->json('brief');
            $t->timestamps();
            $t->index(['workspace_id', 'status']);
        });
        Schema::table('seo_reports', fn (Blueprint $t) => $t->unsignedTinyInteger('score')->nullable());
        Schema::table('pages', fn (Blueprint $t) => $t->char('related', 40)->nullable());
    }

    public function down(): void
    {
        foreach (['seo_pages', 'search_rows', 'search_days', 'tool_keywords', 'tracked_keywords', 'seo_ideas'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('seo_reports', fn (Blueprint $t) => $t->dropColumn('score'));
        Schema::table('pages', fn (Blueprint $t) => $t->dropColumn('related'));
    }
};
