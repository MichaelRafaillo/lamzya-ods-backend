<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Customers\CustomerSegmentMembershipService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ReconcileCustomerSegmentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(CustomerSegmentMembershipService $membership): void
    {
        $membership->reconcileAll();
    }
}
