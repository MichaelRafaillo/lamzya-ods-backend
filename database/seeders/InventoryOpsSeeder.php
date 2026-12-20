<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Inventory\InventoryPurchaseService;
use App\Services\Inventory\InventoryTransferService;
use Illuminate\Database\Seeder;

class InventoryOpsSeeder extends Seeder
{
    public function run(): void
    {
        $actor = User::query()->where('role', UserRole::InventoryUser)->first()
            ?? User::query()->where('username', 'admin')->first();

        $main = Inventory::query()->where('code', 'MAIN')->first();
        $showroom = Inventory::query()->where('code', 'ZML')->first();
        $workshop = Inventory::query()->where('code', 'KHAN')->first();

        if (! $actor || ! $main || ! $showroom || ! $workshop) {
            $this->command?->warn('Inventory ops seed skipped — missing actor or locations.');

            return;
        }

        $variants = ProductVariant::query()->where('status', 'active')->orderBy('id')->get();
        if ($variants->isEmpty()) {
            return;
        }

        foreach ($variants as $index => $variant) {
            $showroomQty = 2 + ($index % 5);
            InventoryStock::query()->updateOrCreate(
                ['inventory_id' => $showroom->id, 'variant_id' => $variant->id],
                [
                    'quantity' => $showroomQty,
                    'reserved_quantity' => 0,
                    'available_quantity' => $showroomQty,
                ],
            );

            $benchQty = 4 + ($index % 6);
            InventoryStock::query()->updateOrCreate(
                ['inventory_id' => $workshop->id, 'variant_id' => $variant->id],
                [
                    'quantity' => $benchQty,
                    'reserved_quantity' => 0,
                    'available_quantity' => $benchQty,
                ],
            );
        }

        if (\App\Models\InventoryPurchase::query()->where('reference', 'PO-KHAN-2026-118')->exists()) {
            return;
        }

        $purchases = app(InventoryPurchaseService::class);
        $transfers = app(InventoryTransferService::class);

        $receiveItems = $variants->take(8)->map(fn (ProductVariant $variant) => [
            'variant_id' => $variant->id,
            'quantity' => 20,
        ])->all();

        $received = $purchases->create([
            'inventory_id' => $main->id,
            'reference' => 'PO-KHAN-2026-118',
            'notes' => 'Weekly casting receipt from Khan el-Khalili benches.',
            'items' => $receiveItems,
        ], $actor);
        $purchases->receive($received, $actor);

        $purchases->create([
            'inventory_id' => $workshop->id,
            'reference' => 'PO-KHAN-2026-119',
            'notes' => 'Open PO — waiting on rhodium bath and clasps.',
            'items' => $variants->slice(8, 4)->map(fn (ProductVariant $variant) => [
                'variant_id' => $variant->id,
                'quantity' => 12,
            ])->values()->all(),
        ], $actor);

        $transferItems = $variants->take(5)->map(fn (ProductVariant $variant) => [
            'variant_id' => $variant->id,
            'quantity' => 2,
        ])->all();

        $approved = $transfers->create([
            'from_inventory_id' => $main->id,
            'to_inventory_id' => $showroom->id,
            'items' => $transferItems,
        ], $actor);
        $transfers->approve($approved, $actor);

        $transfers->create([
            'from_inventory_id' => $workshop->id,
            'to_inventory_id' => $main->id,
            'items' => $variants->slice(5, 3)->map(fn (ProductVariant $variant) => [
                'variant_id' => $variant->id,
                'quantity' => 3,
            ])->values()->all(),
        ], $actor);
    }
}
