<?php
namespace Modules\Car\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\AdminController;
use Modules\Car\Models\Car;
use Modules\Car\Models\CarCategory;
use Modules\Car\Models\CarCategoryTranslation;

/**
 * Car categories (JSON API for the React admin) — mirrors Tour CategoryController.
 */
class CategoryController extends AdminController
{
    public function __construct()
    {
        $this->setActiveMenu(route('car.admin.index'));
    }

    public function callAction($method, $parameters)
    {
        if (!Car::isEnable()) {
            return response()->json(['message' => __('Car module is disabled')], 503);
        }
        return parent::callAction($method, $parameters);
    }

    public function index(Request $request)
    {
        $this->checkPermission('car_manage_attributes');
        $query = CarCategory::query();
        if (!empty($search = $request->query('s'))) {
            $query->where('name', 'LIKE', '%' . $search . '%');
        }
        $query->orderBy('created_at', 'desc');
        return response()->json([
            'data' => [
                'rows'        => $query->get()->toTree(),
                'row'         => new CarCategory(),
                'translation' => new CarCategoryTranslation(),
            ],
        ]);
    }

    public function edit(Request $request, $id)
    {
        $this->checkPermission('car_manage_attributes');
        $row = CarCategory::find($id);
        if (empty($row)) {
            return response()->json(['message' => __('Category not found')], 404);
        }
        return response()->json([
            'data' => [
                'row'               => $row,
                'translation'       => $row->translate($request->query('lang', get_main_lang())),
                'parents'           => CarCategory::get()->toTree(),
                'enable_multi_lang' => true,
            ],
        ]);
    }

    public function store(Request $request, $id)
    {
        $this->checkPermission('car_manage_attributes');
        $validator = Validator::make($request->all(), [
            'name' => 'required',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => __('Validation failed'), 'errors' => $validator->errors()], 422);
        }
        if ($id > 0) {
            $row = CarCategory::find($id);
            if (empty($row)) {
                return response()->json(['message' => __('Category not found')], 404);
            }
        } else {
            $row = new CarCategory();
            $row->status = "publish";
        }

        // A category cannot be its own parent.
        $input = $request->input();
        if (!empty($input['parent_id']) && (int) $input['parent_id'] === (int) $row->id) {
            $input['parent_id'] = null;
        }

        $row->fill($input);
        $res = $row->saveOriginOrTranslation($request->input('lang'), true);
        if (!$res) {
            return response()->json(['message' => __('Could not save category')], 500);
        }
        return response()->json(['message' => __('Category saved'), 'data' => $row]);
    }

    public function bulkEdit(Request $request)
    {
        $this->checkPermission('car_manage_attributes');
        $ids = $request->input('ids');
        $action = $request->input('action');
        if (empty($ids) or !is_array($ids)) {
            return response()->json(['message' => __('Select at least 1 item!')], 422);
        }
        if (empty($action)) {
            return response()->json(['message' => __('Select an Action!')], 422);
        }
        if ($action == "delete") {
            foreach ($ids as $id) {
                $row = CarCategory::where("id", $id)->first();
                if (!empty($row)) {
                    // Detach children and cars before deleting the parent
                    CarCategory::where("parent_id", $id)->update(['parent_id' => null]);
                    Car::where('category_id', $id)->update(['category_id' => null]);
                    $row->delete();
                }
            }
            CarCategory::fixTree();
        } else {
            CarCategory::whereIn("id", $ids)->update(['status' => $action]);
        }
        return response()->json(['message' => __('Updated success!')]);
    }

    public function getForSelect2(Request $request)
    {
        $pre_selected = $request->query('pre_selected');
        $selected = $request->query('selected');

        if ($pre_selected && $selected) {
            $item = CarCategory::find($selected);
            if (empty($item)) {
                return response()->json(['results' => []]);
            }
            return response()->json([
                'results' => [
                    'id'   => $item->id,
                    'text' => $item->name,
                ],
            ]);
        }
        $q = $request->query('q');
        $query = CarCategory::select('id', 'name as text')->where("status", "publish");
        if ($q) {
            $query->where('name', 'like', '%' . $q . '%');
        }
        return response()->json([
            'results' => $query->orderBy('id', 'desc')->limit(50)->get(),
        ]);
    }
}
