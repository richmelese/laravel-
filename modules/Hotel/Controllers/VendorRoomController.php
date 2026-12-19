<?php
namespace Modules\Hotel\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Modules\FrontendController;
use Modules\Core\Models\Attributes;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomTerm;
use Modules\Hotel\Models\HotelRoomTranslation;
use Modules\Location\Models\Location;
use Modules\Hotel\Models\Hotel;

/**
 * Vendor room management (`user/hotel/room/{hotel_id}/…`).
 *
 * A vendor may only manage rooms of their own hotels (or any hotel with `hotel_manage_others`).
 * Rooms can be set up while the hotel is pending approval; guests cannot book them until the
 * hotel itself is published (booking checks the hotel status).
 *
 * JSON for the SPA (Bearer / Accept: application/json); Blade views for the classic theme.
 */
class VendorRoomController extends FrontendController
{
    protected $hotelClass;
    protected $roomTermClass;
    protected $attributesClass;
    protected $locationClass;
    /**
     * @var HotelRoom
     */
    protected $roomClass;
    protected $currentHotel;
    protected $roomTranslationClass;

    public function __construct()
    {
        parent::__construct();
        $this->hotelClass = Hotel::class;
        $this->roomTermClass = HotelRoomTerm::class;
        $this->attributesClass = Attributes::class;
        $this->locationClass = Location::class;
        $this->roomClass = HotelRoom::class;
        $this->roomTranslationClass = HotelRoomTranslation::class;
    }

    protected function wantsApi(Request $request): bool
    {
        return $request->wantsJson() || (bool) $request->bearerToken();
    }

    /** Own hotels only — every vendor holds hotel_update, so that must not unlock other vendors' hotels. */
    protected function hasHotelPermission($hotel_id = false)
    {
        if (empty($hotel_id)) return false;
        $hotel = $this->hotelClass::find($hotel_id);
        if (empty($hotel)) return false;
        if ($hotel->author_id != Auth::id() and !$this->hasPermission('hotel_manage_others')) {
            return false;
        }
        $this->currentHotel = $hotel;
        return true;
    }

    protected function deny(Request $request, ?string $message = null, int $status = 403)
    {
        $message = $message ?: __("You can only manage rooms of your own hotels.");
        if ($this->wantsApi($request)) {
            return response()->json(['status' => false, 'message' => $message], $status);
        }
        abort($status, $message);
    }

    protected function hotelSummary(): array
    {
        $h = $this->currentHotel;

        return ['id' => $h->id, 'title' => $h->title, 'status' => $h->status, 'slug' => $h->slug];
    }

    protected function roomAttributes()
    {
        return $this->attributesClass::where('service', 'hotel_room')->with(['terms'])->get();
    }

    public function index(Request $request, $hotel_id)
    {
        $this->checkPermission('hotel_view');
        if (!$this->hasHotelPermission($hotel_id)) {
            return $this->deny($request);
        }
        $query = $this->roomClass::query()->where('parent_id', $hotel_id)->orderBy('id', 'desc');
        if (!empty($s = trim((string) $request->input('s')))) {
            $query->where('title', 'LIKE', '%' . $s . '%');
        }

        if ($this->wantsApi($request)) {
            $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
            $rows = $query->paginate($perPage);

            $items = collect($rows->items())->map(function ($room) {
                return array_merge($room->toArray(), [
                    'image_url' => $room->image_id ? get_file_url($room->image_id, 'thumb') : null,
                ]);
            })->values();

            return response()->json([
                'data'  => $items,
                'meta'  => [
                    'current_page' => $rows->currentPage(),
                    'per_page'     => $rows->perPage(),
                    'total'        => $rows->total(),
                    'last_page'    => $rows->lastPage(),
                ],
                'hotel' => $this->hotelSummary(),
            ]);
        }

        $data = [
            'rows'        => $query->with(['author'])->paginate(20),
            'breadcrumbs' => [
                ['name' => __('Hotels'), 'url' => route('hotel.vendor.index')],
                ['name' => __('Hotel: :name', ['name' => $this->currentHotel->title]), 'url' => route('hotel.vendor.edit', [$this->currentHotel->id])],
                ['name' => __('All Rooms'), 'class' => 'active'],
            ],
            'page_title'  => __("Room Management"),
            'hotel'       => $this->currentHotel,
            'row'         => new $this->roomClass(),
            'translation' => new $this->roomTranslationClass(),
            'attributes'  => $this->attributesClass::where('service', 'hotel_room')->get(),
        ];
        return view('Hotel::frontend.vendorHotel.room.index', $data);
    }

    public function create(Request $request, $hotel_id)
    {
        $this->checkPermission('hotel_update');
        if (!$this->hasHotelPermission($hotel_id)) {
            return $this->deny($request);
        }
        if ($this->wantsApi($request)) {
            return response()->json(['data' => [
                'row'            => new $this->roomClass(),
                'translation'    => null,
                'selected_terms' => [],
                'attributes'     => $this->roomAttributes(),
                'hotel'          => $this->hotelSummary(),
            ]]);
        }
        $data = [
            'row'               => new $this->roomClass(),
            'translation'       => new $this->roomTranslationClass(),
            'attributes'        => $this->attributesClass::where('service', 'hotel_room')->get(),
            'enable_multi_lang' => true,
            'breadcrumbs'       => [
                ['name' => __('Hotels'), 'url' => route('hotel.vendor.index')],
                ['name' => __('Hotel: :name', ['name' => $this->currentHotel->title]), 'url' => route('hotel.vendor.edit', [$this->currentHotel->id])],
                ['name' => __('All Rooms'), 'url' => route("hotel.vendor.room.index", ['hotel_id' => $this->currentHotel->id])],
                ['name' => __('Create'), 'class' => 'active'],
            ],
            'page_title'        => __("Create Room"),
            'hotel'             => $this->currentHotel,
        ];
        return view('Hotel::frontend.vendorHotel.room.detail', $data);
    }

    public function edit(Request $request, $hotel_id, $id)
    {
        $this->checkPermission('hotel_update');
        if (!$this->hasHotelPermission($hotel_id)) {
            return $this->deny($request);
        }
        $row = $this->roomClass::find($id);
        if (empty($row) or $row->parent_id != $hotel_id) {
            if ($this->wantsApi($request)) {
                return response()->json(['status' => false, 'message' => __('Room not found')], 404);
            }
            return redirect(route('hotel.vendor.room.index', ['hotel_id' => $hotel_id]));
        }
        $translation = $row->translate($request->query('lang'));

        if ($this->wantsApi($request)) {
            return response()->json(['data' => [
                'row'            => $row,
                'translation'    => $translation,
                'selected_terms' => $row->terms->pluck('term_id'),
                'attributes'     => $this->roomAttributes(),
                'hotel'          => $this->hotelSummary(),
            ]]);
        }
        $data = [
            'row'               => $row,
            'translation'       => $translation,
            "selected_terms"    => $row->terms->pluck('term_id'),
            'attributes'        => $this->attributesClass::where('service', 'hotel_room')->get(),
            'enable_multi_lang' => true,
            'breadcrumbs'       => [
                ['name' => __('Hotels'), 'url' => route('hotel.vendor.index')],
                ['name' => __('Hotel: :name', ['name' => $this->currentHotel->title]), 'url' => route('hotel.vendor.edit', [$this->currentHotel->id])],
                ['name' => __('All Rooms'), 'url' => route("hotel.vendor.room.index", ['hotel_id' => $this->currentHotel->id])],
                ['name' => __('Edit room: :name', ['name' => $row->title]), 'class' => 'active'],
            ],
            'page_title'        => __("Edit: :name", ['name' => $row->title]),
            'hotel'             => $this->currentHotel,
        ];
        return view('Hotel::frontend.vendorHotel.room.detail', $data);
    }

    /** Same counting rules as the admin room form: whole numbers, no negatives. */
    public static function roomRules(): array
    {
        return [
            'title'         => 'required|string|max:255',
            'price'         => 'required|numeric|min:0',
            'number'        => 'required|integer|min:1',
            'beds'          => 'nullable|integer|min:0',
            'size'          => 'nullable|max:50',
            'adults'        => 'nullable|integer|min:0',
            'children'      => 'nullable|integer|min:0',
            'min_day_stays' => 'nullable|integer|min:0',
            'terms'         => 'nullable|array',
            'terms.*'       => 'integer',
        ];
    }

    /**
     * "01" is a valid count of 1 (TBP-007): strip leading zeros from plain digit strings
     * so Laravel's `integer` rule (which rejects "01") accepts them; "0" stays 0.
     */
    public static function normalizeCounts(Request $request): void
    {
        $clean = [];
        foreach (['number', 'beds', 'adults', 'children', 'min_day_stays'] as $key) {
            $val = $request->input($key);
            if (is_string($val) && preg_match('/^\s*\d+\s*$/', $val)) {
                $clean[$key] = (string) (int) trim($val);
            }
        }
        if ($clean) {
            $request->merge($clean);
        }
    }

    public static function roomMessages(): array
    {
        return [
            'number.min'        => __('Number of room must be at least 1.'),
            'integer'           => __('The :attribute must be a whole number (no decimals).'),
            'min'               => __('The :attribute cannot be negative.'),
        ];
    }

    public function store(Request $request, $hotel_id, $id)
    {
        $api = $this->wantsApi($request);
        if (is_demo_mode()) {
            return $api
                ? response()->json(['status' => false, 'message' => __("DEMO MODE: can not add data")], 403)
                : redirect()->back()->with('danger', __("DEMO MODE: can not add data"));
        }
        if (!$this->hasHotelPermission($hotel_id)) {
            return $this->deny($request);
        }
        if ($id > 0) {
            $this->checkPermission('hotel_update');
            $row = $this->roomClass::find($id);
            if (empty($row) or $row->parent_id != $hotel_id) {
                return $api
                    ? response()->json(['status' => false, 'message' => __('Room not found')], 404)
                    : redirect(route('hotel.vendor.room.index', ['hotel_id' => $hotel_id]));
            }
        } else {
            $this->checkPermission('hotel_create');
            $row = new $this->roomClass();
            $row->status = "publish";
        }

        // Translations only change text; skip the numeric rules for them.
        if (!$request->input('lang') or is_default_lang($request->input('lang'))) {
            static::normalizeCounts($request);
            $validator = Validator::make($request->all(), static::roomRules(), static::roomMessages(), [
                'number' => __('number of room'), 'min_day_stays' => __('minimum stay'),
            ]);
            if ($validator->fails()) {
                if ($api) {
                    return response()->json(['status' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
                }
                return redirect()->back()->withErrors($validator)->withInput();
            }
        }

        $dataKeys = ['title', 'content', 'image_id', 'gallery', 'price', 'number', 'beds', 'size', 'adults', 'children', 'min_day_stays'];
        $row->fillByAttr($dataKeys, $request->input());
        // Store counts as plain integers ("01" → 1).
        foreach (['number', 'beds', 'adults', 'children', 'min_day_stays'] as $k) {
            if ($row->{$k} !== null && $row->{$k} !== '') {
                $row->{$k} = (int) $row->{$k};
            }
        }
        $row->ical_import_url = $request->ical_import_url;
        if (!$row->exists) {
            $row->parent_id = $hotel_id;
        }
        if ($request->filled('status') && in_array($request->input('status'), ['publish', 'draft'], true)) {
            $row->status = $request->input('status');
        }

        $res = $row->saveOriginOrTranslation($request->input('lang'), true);

        if ($res) {
            if (!$request->input('lang') or is_default_lang($request->input('lang'))) {
                $this->saveTerms($row, $request);
            }
            if ($api) {
                return response()->json([
                    'status'  => true,
                    'message' => $id > 0 ? __('Room updated') : __('Room created'),
                    'data'    => ['id' => $row->id],
                ], $id > 0 ? 200 : 201);
            }
            if ($id > 0) {
                return redirect()->back()->with('success', __('Room updated'));
            }
            return redirect(route('hotel.vendor.room.edit', ['hotel_id' => $hotel_id, 'id' => $row->id]))->with('success', __('Room created'));
        }

        return $api
            ? response()->json(['status' => false, 'message' => __('Could not save the room')], 500)
            : redirect()->back()->with('error', __('Could not save the room'));
    }

    public function saveTerms($row, $request)
    {
        if (empty($request->input('terms'))) {
            $this->roomTermClass::where('target_id', $row->id)->delete();
        } else {
            $term_ids = $request->input('terms');
            foreach ($term_ids as $term_id) {
                $this->roomTermClass::firstOrCreate([
                    'term_id'   => $term_id,
                    'target_id' => $row->id,
                ]);
            }
            $this->roomTermClass::where('target_id', $row->id)->whereNotIn('term_id', $term_ids)->delete();
        }
    }

    public function delete(Request $request, $hotel_id, $id)
    {
        $this->checkPermission('hotel_delete');
        if (!$this->hasHotelPermission($hotel_id)) {
            return $this->deny($request);
        }
        $room = $this->roomClass::where("parent_id", $hotel_id)->where("id", $id)->first();
        if (!empty($room)) {
            $room->delete();
        }
        if ($this->wantsApi($request)) {
            return response()->json(['status' => true, 'message' => __('Room deleted')]);
        }
        return redirect()->back()->with('success', __('Delete room success!'));
    }

    public function bulkEdit(Request $request, $hotel_id, $id)
    {
        $this->checkPermission('hotel_update');
        $api = $this->wantsApi($request);
        if (!$this->hasHotelPermission($hotel_id)) {
            return $this->deny($request);
        }
        $action = $request->input('action');
        $room = $this->roomClass::where("parent_id", $hotel_id)->where("id", $id)->first();
        if (empty($action) or !in_array($action, ['make-hide', 'make-publish'], true)) {
            return $api
                ? response()->json(['status' => false, 'message' => __('Please select an action!')], 422)
                : redirect()->back()->with('error', __('Please select an action!'));
        }
        if (empty($room)) {
            return $api
                ? response()->json(['status' => false, 'message' => __('Room not found')], 404)
                : redirect()->back()->with('error', __('Not Found'));
        }
        $room->status = $action === 'make-hide' ? 'draft' : 'publish';
        $room->save();
        if ($api) {
            return response()->json(['status' => true, 'message' => __('Update success!'), 'data' => ['status' => $room->status]]);
        }
        return redirect()->back()->with('success', __('Update success!'));
    }
}
