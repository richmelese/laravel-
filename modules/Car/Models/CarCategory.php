<?php
namespace Modules\Car\Models;

use App\BaseModel;
use Kalnoy\Nestedset\NodeTrait;
use Illuminate\Database\Eloquent\SoftDeletes;

class CarCategory extends BaseModel
{
    use SoftDeletes;
    use NodeTrait;
    protected $table = 'bc_car_category';
    protected $fillable = [
        'name',
        'content',
        'slug',
        'status',
        'parent_id'
    ];
    protected $slugField     = 'slug';
    protected $slugFromField = 'name';

    protected $translation_class = CarCategoryTranslation::class;

    public static function getModelName()
    {
        return __("Car Category");
    }

    public static function searchForMenu($q = false)
    {
        $query = static::select('id', 'name');
        if (strlen($q)) {
            $query->where('name', 'like', "%" . $q . "%");
        }
        return $query->orderBy('id', 'desc')->limit(10)->get();
    }

    public function getDetailUrl()
    {
        return url(app_get_locale(false, false, '/') . config('car.car_route_prefix', 'car') . '?cat_id[]=' . $this->id);
    }

    public function dataForApi()
    {
        $translation = $this->translate();
        return [
            'id'   => $this->id,
            'name' => $translation->name,
            'slug' => $this->slug,
        ];
    }

    /** @var array<int, array|null> per-request cache for findForApi() */
    protected static $apiCache = [];

    /** API payload for one category id, cached per request (avoids N+1 in car lists). */
    public static function findForApi($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }
        if (!array_key_exists($id, static::$apiCache)) {
            $cat = static::query()->where('status', 'publish')->find($id);
            static::$apiCache[$id] = $cat ? $cat->dataForApi() : null;
        }
        return static::$apiCache[$id];
    }

    /** Published categories for search filters / public dropdowns. */
    public static function getPublishedForApi()
    {
        return static::query()
            ->where('status', 'publish')
            ->orderBy('_lft')
            ->get()
            ->map(function ($cat) {
                return $cat->dataForApi() + ['parent_id' => $cat->parent_id];
            })
            ->values();
    }

    public function cars()
    {
        return $this->hasMany(Car::class, 'category_id', 'id');
    }
}
