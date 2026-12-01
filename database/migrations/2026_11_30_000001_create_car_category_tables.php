<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Car categories (SUV, Sedan, Luxury, …) managed by admin, same shape as
     * tour categories (nested set + translations). Each car gets one category_id.
     */
    public function up()
    {
        if (!Schema::hasTable('bc_car_category')) {
            Schema::create('bc_car_category', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name', 255)->nullable();
                $table->text('content')->nullable();
                $table->string('slug', 255)->nullable()->index();
                $table->string('status', 50)->nullable();
                $table->nestedSet();
                $table->integer('create_user')->nullable();
                $table->integer('update_user')->nullable();
                $table->softDeletes();
                $table->bigInteger('origin_id')->nullable();
                $table->string('lang', 10)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('bc_car_category_translations')) {
            Schema::create('bc_car_category_translations', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->bigInteger('origin_id')->nullable();
                $table->string('locale', 10)->nullable();
                $table->string('name', 255)->nullable();
                $table->text('content')->nullable();
                $table->integer('create_user')->nullable();
                $table->integer('update_user')->nullable();
                $table->timestamps();
                $table->unique(['origin_id', 'locale']);
            });
        }

        if (!Schema::hasColumn('bc_cars', 'category_id')) {
            Schema::table('bc_cars', function (Blueprint $table) {
                $table->unsignedBigInteger('category_id')->nullable()->after('location_id')->index();
            });
        }

        // Seed starter categories once so the admin has something to pick from.
        if (DB::table('bc_car_category')->count() === 0) {
            $names = ['Sedan', 'SUV', 'Hatchback', 'Minivan', 'Pickup Truck', 'Luxury', 'Coupe', 'Convertible'];
            $now = now();
            $lft = 1;
            foreach ($names as $name) {
                DB::table('bc_car_category')->insert([
                    'name'       => $name,
                    'slug'       => Str::slug($name),
                    'status'     => 'publish',
                    '_lft'       => $lft,
                    '_rgt'       => $lft + 1,
                    'parent_id'  => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $lft += 2;
            }
        }
    }

    public function down()
    {
        if (Schema::hasColumn('bc_cars', 'category_id')) {
            Schema::table('bc_cars', function (Blueprint $table) {
                $table->dropColumn('category_id');
            });
        }
        Schema::dropIfExists('bc_car_category_translations');
        Schema::dropIfExists('bc_car_category');
    }
};
