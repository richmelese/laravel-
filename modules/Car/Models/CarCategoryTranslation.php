<?php
namespace Modules\Car\Models;

use App\BaseModel;

class CarCategoryTranslation extends BaseModel
{
    protected $table = 'bc_car_category_translations';
    protected $fillable = [
        'name',
        'content',
    ];
    protected $cleanFields = [
        'content'
    ];
}
