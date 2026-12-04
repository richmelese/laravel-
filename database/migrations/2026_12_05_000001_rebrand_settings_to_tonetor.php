<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Replace the demo "Booking Core" brand name in saved settings (site title, email sender,
 * email header/footer, footer texts, invoice info, contact page, email templates) with "Tonetor".
 * Only the brand text and the demo website (bookingcore.co) change; email addresses are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('core_settings')
            ->where(function ($q) {
                $q->where('val', 'like', '%Booking Core%')
                    ->orWhere('val', 'like', '%BookingCore%')
                    ->orWhere('val', 'like', '%bookingcore.co%');
            })
            ->get(['id', 'val']);

        foreach ($rows as $row) {
            $val = str_replace(
                ['Booking Core', 'BookingCore', 'www.bookingcore.co', 'bookingcore.co'],
                ['Tonetor', 'Tonetor', 'www.tonetor.com', 'tonetor.com'],
                (string) $row->val
            );
            DB::table('core_settings')->where('id', $row->id)->update(['val' => $val]);
        }

        Cache::flush();
    }

    public function down(): void
    {
        // Not reversible: "Tonetor" may also have been entered by hand.
    }
};
