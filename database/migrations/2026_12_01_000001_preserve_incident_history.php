<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accidents', function (Blueprint $table) {
            $table->dropForeign(['bicycleId']);
            $table->unsignedBigInteger('bicycleId')->nullable()->change();
            $table->unsignedBigInteger('bicycleIdSnapshot')->nullable();
            $table->unsignedBigInteger('riderIdSnapshot')->nullable();
            $table->unsignedBigInteger('rentalIdSnapshot')->nullable();
            $table->string('bicycleName')->nullable();
            $table->string('bicycleSerial')->nullable();
            $table->string('rentalReference')->nullable();
            $table->foreign('bicycleId')->references('id')->on('bicycles')->nullOnDelete();
        });

        DB::table('accidents')->orderBy('id')->chunkById(500, function ($incidents): void {
            $bicycles = DB::table('bicycles')
                ->whereIn('id', $incidents->pluck('bicycleId')->filter()->unique())
                ->get()
                ->keyBy('id');
            $rentals = DB::table('rentals')
                ->whereIn('id', $incidents->pluck('rentalId')->filter()->unique())
                ->get()
                ->keyBy('id');
            $riderIds = $incidents->pluck('riderId')
                ->merge($rentals->pluck('riderId'))
                ->filter()
                ->unique();
            $riders = DB::table('users')->whereIn('id', $riderIds)->get()->keyBy('id');

            foreach ($incidents as $incident) {
                $bicycle = $bicycles->get($incident->bicycleId);
                $rental = $rentals->get($incident->rentalId);
                $riderId = $incident->riderId ?: $rental?->riderId;
                $rider = $riders->get($riderId);

                DB::table('accidents')->where('id', $incident->id)->update([
                    'bicycleIdSnapshot' => $incident->bicycleIdSnapshot ?? $incident->bicycleId,
                    'riderIdSnapshot' => $incident->riderIdSnapshot ?? $riderId,
                    'rentalIdSnapshot' => $incident->rentalIdSnapshot ?? $incident->rentalId,
                    'bicycleName' => $incident->bicycleName ?: $bicycle?->name,
                    'bicycleSerial' => $incident->bicycleSerial ?: $bicycle?->serialNumber,
                    'rentalReference' => $incident->rentalReference ?: $rental?->rentalId,
                    'riderName' => $incident->riderName ?: ($rental?->riderName ?: $rider?->name),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('accidents', function (Blueprint $table) {
            $table->dropColumn([
                'bicycleIdSnapshot',
                'riderIdSnapshot',
                'rentalIdSnapshot',
                'bicycleName',
                'bicycleSerial',
                'rentalReference',
            ]);
        });
    }
};
