<?php
namespace Modules\Car\Controllers;

use App\Http\Controllers\Controller;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Car\Models\Car;
use Modules\Car\Models\CarCategory;

/**
 * Public "car rental companies" API: vendors who own published cars,
 * and one vendor's storefront (cars grouped by category).
 * Only public fields are returned (no email / phone).
 */
class VendorController extends Controller
{
    /** Owner column: author_id, falling back to create_user for legacy rows. */
    protected const OWNER_SQL = 'COALESCE(bc_cars.author_id, bc_cars.create_user)';

    /** GET /api/car/vendors?q=rahel */
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $stats = DB::table('bc_cars')
            ->whereNull('bc_cars.deleted_at')
            ->where('bc_cars.status', 'publish')
            ->selectRaw(self::OWNER_SQL . ' as owner_id')
            ->selectRaw('COUNT(*) as car_count')
            ->selectRaw('MIN(CASE WHEN IFNULL(bc_cars.sale_price,0) > 0 THEN bc_cars.sale_price ELSE bc_cars.price END) as min_price')
            ->groupBy(DB::raw(self::OWNER_SQL))
            ->havingRaw('owner_id IS NOT NULL')
            ->get()
            ->keyBy('owner_id');

        if ($stats->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $users = User::query()->whereIn('id', $stats->keys()->all())->get();

        $rows = $users->map(function (User $user) use ($stats) {
            return $this->vendorSummary($user, $stats[$user->id]);
        })->filter(function ($row) use ($q) {
            if ($q === '') return true;
            return mb_stripos($row['name'], $q) !== false
                || mb_stripos(implode(' ', array_column($row['categories'], 'name')), $q) !== false;
        })->sortByDesc('car_count')->values();

        return response()->json(['data' => $rows]);
    }

    /** GET /api/car/vendor/{id} */
    public function show(Request $request, $id)
    {
        $user = User::query()->find((int) $id);
        if (!$user) {
            return response()->json(['message' => __('Vendor not found')], 404);
        }

        $cars = Car::query()
            ->where('status', 'publish')
            ->whereRaw(self::OWNER_SQL . ' = ?', [$user->id])
            ->with(['location', 'translation', 'hasWishList', 'category'])
            ->orderBy('id', 'desc')
            ->get();

        if ($cars->isEmpty()) {
            return response()->json(['message' => __('This vendor has no cars yet')], 404);
        }

        $minPrice = $cars->map(function ($c) {
            return ($c->sale_price > 0) ? $c->sale_price : $c->price;
        })->min();

        $summary = $this->vendorSummary($user, (object) [
            'car_count' => $cars->count(),
            'min_price' => $minPrice,
        ]);

        // Hero cover: first car banner, else first car photo.
        $coverCar = $cars->first(fn ($c) => !empty($c->banner_image_id)) ?: $cars->first(fn ($c) => !empty($c->image_id));
        $cover = null;
        if ($coverCar) {
            $cover = get_file_url($coverCar->banner_image_id ?: $coverCar->image_id, 'full') ?: null;
        }
        $summary['cover_image'] = $cover;

        return response()->json([
            'data' => [
                'vendor' => $summary,
                'cars'   => $cars->map(function (Car $car) {
                    $row = $car->dataForApi();
                    $row['slug'] = $car->slug;
                    return $row;
                })->values(),
            ],
        ]);
    }

    protected function vendorSummary(User $user, $stat): array
    {
        $categoryCounts = DB::table('bc_cars')
            ->join('bc_car_category', 'bc_car_category.id', '=', 'bc_cars.category_id')
            ->whereNull('bc_cars.deleted_at')
            ->where('bc_cars.status', 'publish')
            ->where('bc_car_category.status', 'publish')
            ->whereRaw(self::OWNER_SQL . ' = ?', [$user->id])
            ->groupBy('bc_car_category.id', 'bc_car_category.name', 'bc_car_category.slug')
            ->orderBy('bc_car_category.name')
            ->get([
                'bc_car_category.id',
                'bc_car_category.name',
                'bc_car_category.slug',
                DB::raw('COUNT(*) as count'),
            ])
            ->map(function ($r) {
                return ['id' => (int) $r->id, 'name' => $r->name, 'slug' => $r->slug, 'count' => (int) $r->count];
            })
            ->all();

        $location = trim(implode(', ', array_filter([$user->city, $user->country])));

        return [
            'id'          => $user->id,
            'name'        => trim($user->getDisplayName()) ?: __('Car rental'),
            'avatar_url'  => $user->getAvatarUrl() ?: null,
            'bio'         => $user->bio ? strip_tags((string) $user->bio) : null,
            'location'    => $location !== '' ? $location : null,
            'member_since'=> optional($user->created_at)->toIso8601String(),
            'is_verified' => (bool) ($user->is_verified ?? false),
            'car_count'   => (int) ($stat->car_count ?? 0),
            'min_price'   => isset($stat->min_price) ? (float) $stat->min_price : null,
            'categories'  => $categoryCounts,
        ];
    }
}
