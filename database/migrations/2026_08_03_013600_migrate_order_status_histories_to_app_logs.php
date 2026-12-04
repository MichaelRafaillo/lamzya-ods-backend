<?php

declare(strict_types=1);

use App\Models\Order;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_status_histories') || ! Schema::hasTable('app_logs')) {
            return;
        }

        $orderMorph = (new Order)->getMorphClass();

        DB::table('order_status_histories')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($orderMorph): void {
                $inserts = [];

                foreach ($rows as $row) {
                    $to = (string) $row->to_status;
                    $title = $row->from_status === null
                        ? 'Order created'
                        : 'Order set to '.$this->statusLabel($to);

                    $inserts[] = [
                        'loggable_type' => $orderMorph,
                        'loggable_id' => $row->order_id,
                        'type' => 'info',
                        'title' => $title,
                        'description' => $row->note,
                        'created_by' => $row->changed_by,
                        'meta' => json_encode([
                            'from_status' => $row->from_status,
                            'to_status' => $row->to_status,
                            'migrated_from' => 'order_status_histories',
                            'legacy_id' => $row->id,
                        ], JSON_THROW_ON_ERROR),
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at ?? $row->created_at,
                    ];
                }

                if ($inserts !== []) {
                    DB::table('app_logs')->insert($inserts);
                }
            });

        Schema::dropIfExists('order_status_histories');
    }

    public function down(): void
    {
        Schema::create('order_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'new' => 'New',
            'on_hold' => 'On Hold',
            'no_answer' => 'No Answer',
            'cancelled_on_confirmation' => 'Cancelled on Confirmation',
            'confirmed' => 'Confirmed',
            'packaged', 'printed' => 'Packaged',
            'fulfilled' => 'Fulfilled',
            'paid' => 'Paid',
            'cancelled_in_delivery' => 'Cancelled in Delivery',
            default => ucwords(str_replace('_', ' ', $status)),
        };
    }
};
