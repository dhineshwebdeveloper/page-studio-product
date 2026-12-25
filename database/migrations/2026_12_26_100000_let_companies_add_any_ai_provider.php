<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_connections', function (Blueprint $table) {
            $table->string('label', 60)->default('')->after('provider'); // name of a custom provider, '' for known ones
            $table->string('base_url')->nullable()->after('label');      // custom providers only
        });
        // The new index first: the workspace foreign key always needs one.
        Schema::table('ai_connections', fn (Blueprint $table) => $table->unique(['workspace_id', 'provider', 'label']));
        Schema::table('ai_connections', fn (Blueprint $table) => $table->dropUnique(['workspace_id', 'provider']));
    }

    public function down(): void
    {
        Schema::table('ai_connections', fn (Blueprint $table) => $table->unique(['workspace_id', 'provider']));
        Schema::table('ai_connections', function (Blueprint $table) {
            $table->dropUnique(['workspace_id', 'provider', 'label']);
            $table->dropColumn(['label', 'base_url']);
        });
    }
};
