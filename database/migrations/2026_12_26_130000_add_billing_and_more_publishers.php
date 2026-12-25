<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('gateway', 20);               // stripe | razorpay
            $table->string('gateway_id', 100)->unique(); // the subscription's id there
            $table->string('customer_id', 100)->nullable();
            $table->string('plan', 40)->nullable();
            $table->string('status', 30);                // the gateway's own word
            $table->boolean('is_good')->default(false);  // may this company write and publish?
            $table->string('pay_url', 500)->nullable();  // Razorpay: where the owner approves the mandate
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->boolean('ends_after_period')->default(false);
            $table->timestamps();
        });
        Schema::table('sites', fn (Blueprint $table) => $table->json('settings')->nullable()->after('secret'));
        Schema::table('data_sources', fn (Blueprint $table) => $table->boolean('auto_sync')->default(false));
    }

    public function down(): void
    {
        Schema::table('data_sources', fn (Blueprint $table) => $table->dropColumn('auto_sync'));
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn('settings'));
        Schema::dropIfExists('subscriptions');
    }
};
