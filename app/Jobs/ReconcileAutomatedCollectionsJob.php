<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\CollectionType;
use App\Models\Collection;
use App\Services\Catalog\CollectionMembershipService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ReconcileAutomatedCollectionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(CollectionMembershipService $membership): void
    {
        Collection::query()
            ->where('type', CollectionType::Automated)
            ->with('rules')
            ->each(function (Collection $collection) use ($membership): void {
                $membership->syncAutomated($collection);
            });
    }
}
