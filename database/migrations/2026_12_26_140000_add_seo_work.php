<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('tool', 20);                  // semrush | ahrefs
            $table->text('api_key');                     // encrypted
            $table->string('country', 2)->default('us');
            $table->boolean('with_audit')->default(false); // also read the tool's own site audit
            $table->string('last_error', 500)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'tool']);
        });

        Schema::create('seo_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('url');
            $table->string('status', 20);                // running | done | failed
            $table->unsignedInteger('pages')->default(0);
            $table->unsignedInteger('good_pages')->default(0);
            $table->boolean('is_complete')->default(true); // false: the page limit or time ran out
            $table->json('tools')->nullable();           // numbers from Semrush and Ahrefs
            $table->json('counts')->nullable();
            $table->text('summary')->nullable();         // written by the AI
            $table->string('error', 500)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seo_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->nullable()->constrained()->cascadeOnDelete(); // a page made here
            $table->string('kind', 30);
            $table->char('fingerprint', 40);             // kind + address: the same problem keeps one row
            $table->string('url', 500);
            $table->string('level', 10);                 // error | warning | notice
            $table->json('problems');                    // [{code, text}]
            $table->json('details')->nullable();         // current title, keywords, numbers
            $table->string('status', 20);                // see SeoIssue
            $table->json('proposal')->nullable();        // {before, after, notes}
            $table->json('result')->nullable();          // what we saw on the live page, position before and after
            $table->string('error', 500)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'fingerprint']);
            $table->index(['workspace_id', 'status']);
        });

        Schema::table('workspaces', fn (Blueprint $table) => $table->json('seo')->nullable()); // {url, weekly}
    }

    public function down(): void
    {
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('seo'));
        Schema::dropIfExists('seo_issues');
        Schema::dropIfExists('seo_reports');
        Schema::dropIfExists('seo_connections');
    }
};
