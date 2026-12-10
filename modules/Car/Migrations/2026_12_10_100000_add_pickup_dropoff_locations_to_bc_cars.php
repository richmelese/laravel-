<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pick-up and drop-off places a car owner offers; customers choose from them when booking. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bc_cars', function (Blueprint $table) {
            if (! Schema::hasColumn('bc_cars', 'pickup_locations')) {
                $table->text('pickup_locations')->nullable();
            }
            if (! Schema::hasColumn('bc_cars', 'dropoff_locations')) {
                $table->text('dropoff_locations')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('bc_cars', function (Blueprint $table) {
            $table->dropColumn(['pickup_locations', 'dropoff_locations']);
        });
    }
};
