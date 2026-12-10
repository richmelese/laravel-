<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replace the demo "Booking Core" brand left in saved content (pages, page-builder templates,
 * news, locations) with "Tonetor". Settings were handled by 2026_12_05_000001.
 * Email addresses such as contact@bookingcore.test are left alone.
 */
return new class extends Migration
{
    private array $targets = [
        'core_pages' => ['title', 'content', 'short_desc'],
        'core_page_translations' => ['title', 'content', 'short_desc'],
        'core_templates' => ['title', 'content'],
        'core_template_translations' => ['title', 'content'],
        'core_news' => ['title', 'content'],
        'core_news_translations' => ['title', 'content'],
        'bc_locations' => ['name', 'content'],
        'bc_location_translations' => ['name', 'content'],
    ];

    public function up(): void
    {
        $search = ['Booking Core', 'BookingCore', 'dev.bookingcore.co', 'www.bookingcore.com', 'www.bookingcore.co', 'bookingcore.com', 'bookingcore.co'];
        $replace = ['Tonetor', 'Tonetor', 'tonetor.com', 'www.tonetor.com', 'www.tonetor.com', 'tonetor.com', 'tonetor.com'];

        foreach ($this->targets as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $columns = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($table, $c)));
            if (! $columns) {
                continue;
            }

            $rows = DB::table($table)
                ->where(function ($q) use ($columns) {
                    foreach ($columns as $c) {
                        $q->orWhere($c, 'like', '%Booking Core%')
                            ->orWhere($c, 'like', '%BookingCore%')
                            ->orWhere($c, 'like', '%bookingcore.co%');
                    }
                })
                ->get(array_merge(['id'], $columns));

            foreach ($rows as $row) {
                $update = [];
                foreach ($columns as $c) {
                    if ($row->{$c} === null) {
                        continue;
                    }
                    $new = str_replace($search, $replace, (string) $row->{$c});
                    if ($new !== $row->{$c}) {
                        $update[$c] = $new;
                    }
                }
                if ($update) {
                    DB::table($table)->where('id', $row->id)->update($update);
                }
            }
        }

        Cache::flush();
    }

    public function down(): void
    {
        // Not reversible.
    }
};
