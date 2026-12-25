<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->json('outline')->nullable(); // the headings of the approved text
            $table->string('write_token', 16)->nullable(); // which writing job may touch it
        });
        Schema::table('data_sources', fn (Blueprint $table) => $table->json('removed')->nullable()); // addresses deleted here
    }

    public function down(): void
    {
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn(['outline', 'write_token']));
        Schema::table('data_sources', fn (Blueprint $table) => $table->dropColumn('removed'));
    }
};
