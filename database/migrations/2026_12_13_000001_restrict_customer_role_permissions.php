<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Customers must not reach vendor or admin features: those come only after an admin approves a
 * vendor-upgrade request (which switches the user to the vendor role). Remove every permission
 * from the customer role except the harmless ones customers use themselves (e.g. avatar upload).
 */
return new class extends Migration
{
    private array $keep = ['media_upload'];

    public function up(): void
    {
        $roleIds = DB::table('core_roles')->where('code', 'customer')->pluck('id');
        if ($roleIds->isEmpty()) {
            return;
        }

        $removed = DB::table('core_role_permissions')
            ->whereIn('role_id', $roleIds)
            ->whereNotIn('permission', $this->keep)
            ->pluck('permission')
            ->all();

        if ($removed) {
            DB::table('core_role_permissions')
                ->whereIn('role_id', $roleIds)
                ->whereNotIn('permission', $this->keep)
                ->delete();
            Log::info('Removed vendor/admin permissions from the customer role', ['permissions' => $removed]);
        }

        Cache::flush();
    }

    public function down(): void
    {
        // Not restored on purpose: customers must not hold vendor/admin permissions.
    }
};
