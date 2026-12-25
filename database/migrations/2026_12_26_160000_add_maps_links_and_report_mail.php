<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seo_ideas', fn (Blueprint $t) => $t->foreignId('page_id')->nullable()->constrained()->nullOnDelete()); // the page made from it
        Schema::table('google_connections', fn (Blueprint $t) => $t->text('places_key')->nullable()); // encrypted
        Schema::table('google_connections', fn (Blueprint $t) => $t->json('ai')->nullable()); // seen in Google's AI answers

        // Our place in Google Maps for one search, seen from nine points around the company. Nothing of Google's own content is kept.
        Schema::create('map_ranks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('term', 200);
            $t->unsignedSmallInteger('km');
            $t->json('ranks'); // north-west to south-east; null: not among the first 20
            $t->timestamp('created_at');
            $t->index(['workspace_id', 'term', 'id']);
        });

        // Websites that link to a competitor and not to us.
        Schema::create('link_prospects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('domain', 200);
            $t->unsignedTinyInteger('authority')->default(0);
            $t->json('rivals');
            $t->string('tool', 20);
            $t->string('status', 10)->default('open'); // open, asked, won, dismissed
            $t->timestamps();
            $t->unique(['workspace_id', 'domain']);
        });

        // What an AI assistant answered to a question of a customer.
        Schema::create('ai_answers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('provider', 20);
            $t->string('question', 200);
            $t->boolean('named');
            $t->boolean('linked');
            $t->json('rivals');
            $t->json('sources'); // websites the answer names as its source
            $t->text('answer');
            $t->timestamp('asked_at'); // the same for all answers of one round
            $t->index(['workspace_id', 'asked_at']);
        });

        // News of the search engines, the same for every company.
        Schema::create('search_updates', function (Blueprint $t) {
            $t->id();
            $t->string('key', 64)->unique();
            $t->string('source', 20); // ranking, google, bing
            $t->string('title', 300);
            $t->string('url', 500);
            $t->text('text');
            $t->timestamp('begins_at');
            $t->timestamp('ends_at')->nullable();
            $t->index('begins_at');
        });

        Schema::create('seo_advice', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->text('summary');
            $t->json('items');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_advice');
        Schema::dropIfExists('search_updates');
        Schema::dropIfExists('ai_answers');
        Schema::dropIfExists('link_prospects');
        Schema::dropIfExists('map_ranks');
        Schema::table('google_connections', fn (Blueprint $t) => $t->dropColumn(['places_key', 'ai']));
        Schema::table('seo_ideas', fn (Blueprint $t) => $t->dropConstrainedForeignId('page_id'));
    }
};
