<?php
/**
 * Created by PhpStorm.
 * User: Admin
 * Date: 7/30/2019
 * Time: 1:56 PM
 */
namespace Modules\Space\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\AdminController;
use Modules\Core\Events\CreatedServicesEvent;
use Modules\Core\Events\UpdatedServiceEvent;
use Modules\Core\Models\Attributes;
use Modules\Location\Models\Location;
use Modules\Location\Models\LocationCategory;
use Modules\Space\Models\Space;
use Modules\Space\Models\SpaceTerm;
use Modules\Space\Models\SpaceTranslation;

class SpaceController extends AdminController
{
    protected $space;
    protected $space_translation;
    protected $space_term;
    protected $attributes;
    protected $location;
    /**
     * @var string
     */
    private $locationCategoryClass;

    public function __construct()
    {
        $this->setActiveMenu(route('space.admin.index'));
        $this->space = Space::class;
        $this->space_translation = SpaceTranslation::class;
        $this->space_term = SpaceTerm::class;
        $this->attributes = Attributes::class;
        $this->location = Location::class;
        $this->locationCategoryClass = LocationCategory::class;
    }

    public function callAction($method, $parameters)
    {
        if (! Space::isEnable()) {
            $request = request();
            if ($request && ($request->wantsJson() || $request->is('api-admin/*'))) {
                return response()->json(['message' => __('Space module is disabled')], 503);
            }

            return redirect('/');
        }

        return parent::callAction($method, $parameters);
    }

    protected function isApiRequest(Request $request): bool
    {
        return $request->wantsJson() || $request->is('api-admin/*');
    }

    public function index(Request $request)
    {
        $this->checkPermission('space_view');
        $query = $this->space::query() ;
        $query->orderBy('id', 'desc');
        if (!empty($space_name = $request->input('s'))) {
            $query->where('title', 'LIKE', '%' . $space_name . '%');
            $query->orderBy('title', 'asc');
        }
        if (!empty($is_featured = $request->input('is_featured'))) {
            $query->where('is_featured', 1);
        }
        if (!empty($location_id = $request->query('location_id'))) {
            $query->where('location_id', $location_id);
        }
        if ($this->hasPermission('space_manage_others')) {
            if (!empty($author = $request->input('vendor_id'))) {
                $query->where('author_id', $author);
            }
        } else {
            $query->where('author_id', Auth::id());
        }
        $perPage = (int) $request->query('per_page', 20);
        if ($perPage <= 0) {
            $perPage = 20;
        }
        $data = [
            'rows'               => $query->with(['author'])->paginate($perPage),
            'space_manage_others' => $this->hasPermission('space_manage_others'),
            'breadcrumbs'        => [
                [
                    'name' => __('Spaces'),
                    'url'  => route('space.admin.index')
                ],
                [
                    'name'  => __('All'),
                    'class' => 'active'
                ],
            ],
            'page_title'=>__("Space Management")
        ];
        if ($this->isApiRequest($request)) {
            return response()->json([
                'data' => $data['rows']->items(),
                'meta' => [
                    'current_page' => $data['rows']->currentPage(),
                    'per_page'     => $data['rows']->perPage(),
                    'total'        => $data['rows']->total(),
                    'last_page'    => $data['rows']->lastPage(),
                ],
                'space_manage_others' => $data['space_manage_others'],
            ]);
        }

        return view('Space::admin.index', $data);
    }

    public function recovery(Request $request)
    {
        $this->checkPermission('space_view');
        $query = $this->space::onlyTrashed() ;
        $query->orderBy('id', 'desc');
        if (!empty($space_name = $request->input('s'))) {
            $query->where('title', 'LIKE', '%' . $space_name . '%');
            $query->orderBy('title', 'asc');
        }

        if ($this->hasPermission('space_manage_others')) {
            if (!empty($author = $request->input('vendor_id'))) {
                $query->where('author_id', $author);
            }
        } else {
            $query->where('author_id', Auth::id());
        }
        $perPage = (int) $request->query('per_page', 20);
        if ($perPage <= 0) {
            $perPage = 20;
        }
        $data = [
            'rows'               => $query->with(['author'])->paginate($perPage),
            'space_manage_others' => $this->hasPermission('space_manage_others'),
            'recovery'           => 1,
            'breadcrumbs'        => [
                [
                    'name' => __('Spaces'),
                    'url'  => route('space.admin.index')
                ],
                [
                    'name'  => __('Recovery'),
                    'class' => 'active'
                ],
            ],
            'page_title'=>__("Recovery Space Management")
        ];
        if ($this->isApiRequest($request)) {
            return response()->json([
                'data' => $data['rows']->items(),
                'meta' => [
                    'current_page' => $data['rows']->currentPage(),
                    'per_page'     => $data['rows']->perPage(),
                    'total'        => $data['rows']->total(),
                    'last_page'    => $data['rows']->lastPage(),
                ],
                'recovery' => true,
                'space_manage_others' => $data['space_manage_others'],
            ]);
        }

        return view('Space::admin.index', $data);
    }

    public function create(Request $request)
    {
        $this->checkPermission('space_create');
        $row = new $this->space();
        $row->fill([
            'status' => 'publish'
        ]);
        $data = [
            'row'            => $row,
            'attributes'     => $this->attributes::where('service', 'space')->get(),
            'space_location' => $this->location::where('status', 'publish')->get()->toTree(),
            'location_category' => $this->locationCategoryClass::where('status', 'publish')->get(),
            'translation'    => new $this->space_translation(),
            'breadcrumbs'    => [
                [
                    'name' => __('Spaces'),
                    'url'  => route('space.admin.index')
                ],
                [
                    'name'  => __('Add Space'),
                    'class' => 'active'
                ],
            ],
            'page_title'     => __("Add new Space")
        ];
        if ($this->isApiRequest($request)) {
            return response()->json([
                'data' => [
                    'row'               => $data['row'],
                    'attributes'        => $data['attributes'],
                    'space_location'    => $data['space_location'],
                    'location_category' => $data['location_category'],
                    'translation'       => $data['translation'],
                ],
            ]);
        }
        return view('Space::admin.detail', $data);
    }

    public function edit(Request $request, $id)
    {
        $this->checkPermission('space_update');
        $row = $this->space::find($id);
        if (empty($row)) {
            if ($this->isApiRequest($request)) {
                return response()->json(['message' => __('Space not found')], 404);
            }
            return redirect(route('space.admin.index'));
        }
        $translation = $row->translate($request->query('lang', get_main_lang()));
        if (!$this->hasPermission('space_manage_others')) {
            if ($row->author_id != Auth::id()) {
                if ($this->isApiRequest($request)) {
                    return response()->json(['message' => __('Forbidden')], 403);
                }
                return redirect(route('space.admin.index'));
            }
        }
        $data = [
            'row'               => $row,
            'translation'       => $translation,
            'selected_terms'    => $row->terms->pluck('term_id'),
            'attributes'        => $this->attributes::where('service', 'space')->get(),
            'space_location'    => $this->location::where('status', 'publish')->get()->toTree(),
            'location_category' => $this->locationCategoryClass::where('status', 'publish')->get(),
            'enable_multi_lang' => true,
            'breadcrumbs'       => [
                [
                    'name' => __('Spaces'),
                    'url'  => route('space.admin.index')
                ],
                [
                    'name'  => __('Edit Space'),
                    'class' => 'active'
                ],
            ],
            'page_title' => __("Edit: :name", ['name' => $row->title])
        ];
        if ($this->isApiRequest($request)) {
            return response()->json([
                'data' => [
                    'row'               => $data['row'],
                    'translation'       => $data['translation'],
                    'selected_terms'    => $data['selected_terms'],
                    'attributes'        => $data['attributes'],
                    'space_location'    => $data['space_location'],
                    'location_category' => $data['location_category'],
                    'enable_multi_lang' => $data['enable_multi_lang'],
                ],
            ]);
        }
        return view('Space::admin.detail', $data);
    }

    public function store(Request $request, $id)
    {
        if (is_demo_mode()) {
            if ($this->isApiRequest($request)) return response()->json(['message' => __('DEMO MODE: can not add data')], 403);
            return redirect()->back()->with('danger', __("DEMO MODE: can not add data"));
        }
        \App\Support\ListingNumericRules::validate($request, 'space');
        $request->validate([
            'video' => 'nullable|url'
        ]);
        if ($id > 0) {
            $this->checkPermission('space_update');
            $row = $this->space::find($id);
            if (empty($row)) {
                if ($this->isApiRequest($request)) return response()->json(['message' => __('Space not found')], 404);
                return redirect(route('space.admin.index'));
            }
            if ($row->author_id != Auth::id() && !$this->hasPermission('space_manage_others')) {
                if ($this->isApiRequest($request)) return response()->json(['message' => __('Forbidden')], 403);
                return redirect(route('space.admin.index'));
            }
        } else {
            $this->checkPermission('space_create');
            $row = new $this->space();
            $row->status = "publish";
        }
        $dataKeys = [
            'title',
            'content',
            'price',
            'is_instant',
            'status',
            'video',
            'faqs',
            'image_id',
            'banner_image_id',
            'gallery',
            'bed',
            'bathroom',
            'square',
            'location_id',
            'address',
            'map_lat',
            'map_lng',
            'map_zoom',
            'sale_price',
            'max_guests',
            'enable_extra_price',
            'extra_price',
            'is_featured',
            'default_state',
            'min_day_before_booking',
            'min_day_stays',
            'surrounding',
            'discount_by_days',
        ];
        if ($this->hasPermission('space_manage_others')) {
            $dataKeys[] = 'author_id';
        }

        $row->fillByAttr($dataKeys, $request->input());
        if ($request->input('slug')) {
            $row->slug = $request->input('slug');
        }
        $row->ical_import_url    = $request->ical_import_url;
        $row->enable_service_fee = $request->input('enable_service_fee');
        $row->service_fee        = $request->input('service_fee');

        $res = $row->saveOriginOrTranslation($request->input('lang'), true);

        if ($res) {
            if (!$request->input('lang') || is_default_lang($request->input('lang'))) {
                $this->saveTerms($row, $request);
            }
            if ($id > 0) {
                event(new UpdatedServiceEvent($row));
                if ($this->isApiRequest($request)) {
                    return response()->json(['message' => __('Space updated'), 'data' => $row->fresh()]);
                }
                return back()->with('success', __('Space updated'));
            } else {
                event(new CreatedServicesEvent($row));
                if ($this->isApiRequest($request)) {
                    return response()->json(['message' => __('Space created'), 'data' => $row->fresh()], 201);
                }
                return redirect(route('space.admin.edit', $row->id))->with('success', __('Space created'));
            }
        }
        if ($this->isApiRequest($request)) {
            return response()->json(['message' => __('Could not save space')], 500);
        }
    }

    public function saveTerms($row, $request)
    {
        $this->checkPermission('space_manage_attributes');
        if (empty($request->input('terms'))) {
            $this->space_term::where('target_id', $row->id)->delete();
        } else {
            $term_ids = $request->input('terms');
            foreach ($term_ids as $term_id) {
                $this->space_term::firstOrCreate([
                    'term_id' => $term_id,
                    'target_id' => $row->id
                ]);
            }
            $this->space_term::where('target_id', $row->id)->whereNotIn('term_id', $term_ids)->delete();
        }
    }

    public function bulkEdit(Request $request)
    {
        $ids    = $request->input('ids');
        $action = $request->input('action');

        if (empty($ids) || !is_array($ids)) {
            if ($this->isApiRequest($request)) return response()->json(['message' => __('No items selected!')], 422);
            return redirect()->back()->with('error', __('No items selected!'));
        }
        if (empty($action)) {
            if ($this->isApiRequest($request)) return response()->json(['message' => __('Please select an action!')], 422);
            return redirect()->back()->with('error', __('Please select an action!'));
        }

        switch ($action) {
            case "delete":
                foreach ($ids as $id) {
                    $query = $this->space::where("id", $id);
                    if (!$this->hasPermission('space_manage_others')) {
                        $query->where("author_id", Auth::id());
                        $this->checkPermission('space_delete');
                    }
                    $row = $query->first();
                    if (!empty($row)) { $row->delete(); event(new UpdatedServiceEvent($row)); }
                }
                $msg = __('Deleted success!');
                break;
            case "permanently_delete":
                foreach ($ids as $id) {
                    $query = $this->space::where("id", $id);
                    if (!$this->hasPermission('space_manage_others')) {
                        $query->where("author_id", Auth::id());
                        $this->checkPermission('space_delete');
                    }
                    $row = $query->withTrashed()->first();
                    if ($row) $row->forceDelete();
                }
                $msg = __('Permanently delete success!');
                break;
            case "recovery":
                foreach ($ids as $id) {
                    $query = $this->space::withTrashed()->where("id", $id);
                    if (!$this->hasPermission('space_manage_others')) {
                        $query->where("author_id", Auth::id());
                        $this->checkPermission('space_delete');
                    }
                    $row = $query->first();
                    if (!empty($row)) { $row->restore(); event(new UpdatedServiceEvent($row)); }
                }
                $msg = __('Recovery success!');
                break;
            case "clone":
                $this->checkPermission('space_create');
                foreach ($ids as $id) {
                    (new $this->space())->saveCloneByID($id);
                }
                $msg = __('Clone success!');
                break;
            default:
                foreach ($ids as $id) {
                    $query = $this->space::where("id", $id);
                    if (!$this->hasPermission('space_manage_others')) {
                        $query->where("author_id", Auth::id());
                        $this->checkPermission('space_update');
                    }
                    $row = $query->first();
                    if (!empty($row)) { $row->status = $action; $row->save(); event(new UpdatedServiceEvent($row)); }
                }
                $msg = __('Update success!');
                break;
        }

        if ($this->isApiRequest($request)) return response()->json(['message' => $msg]);
        return redirect()->back()->with('success', $msg);
    }

    public function getForSelect2(Request $request)
    {
        $pre_selected = $request->query('pre_selected');
        $selected = $request->query('selected');
        if ($pre_selected && $selected) {
            if (is_array($selected)) {
                $items = $this->space::select('id', 'title as text')->whereIn('id', $selected)->take(50)->get();
            } else {
                $items = $this->space::find($selected);
            }

            return [
                'results'=>$items
            ];
        }
        $q = $request->query('q');
        $query = $this->space::select('id', 'title as text')->where("status", "publish");
        if ($q) {
            $query->where('title', 'like', '%' . $q . '%');
        }
        $res = $query->orderBy('id', 'desc')->limit(20)->get();
        return $this->sendSuccess([
            'results' => $res
        ]);
    }
}
