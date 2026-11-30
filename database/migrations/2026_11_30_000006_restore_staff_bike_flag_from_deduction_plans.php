<?php

use App\Models\Bike;
use App\Models\TechnicianBikeDeduction;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        TechnicianBikeDeduction::with(['jobCard.intake.bike', 'jobCard.quickBike', 'bike'])
            ->orderByDesc('id')
            ->chunkById(200, function ($plans) {
                foreach ($plans as $plan) {
                    $bike = $plan->bike ?: $plan->jobCard?->bike;
                    if (! $bike || ! $bike->exists) {
                        continue;
                    }
                    if (! $bike->is_technician_bike || ! $bike->technician_id) {
                        Bike::whereKey($bike->id)->update([
                            'is_technician_bike' => true,
                            'technician_id' => $plan->technician_id,
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Intentional no-op: keep restored staff bike ownership links.
    }
};
