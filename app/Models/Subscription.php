<?php

namespace App\Models;

use App\Billing\Gateway;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** What a company pays for. A copy: the truth is at Stripe or Razorpay (see Billing::sync). */
class Subscription extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_good' => 'boolean', 'ends_after_period' => 'boolean', 'trial_ends_at' => 'datetime', 'period_ends_at' => 'datetime'];
    }

    public function gatewayClient(): Gateway
    {
        return Gateway::for($this->gateway);
    }
}
