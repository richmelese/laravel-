<?php


namespace Modules\User\Models;



use App\BaseModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\User\Helpers\PermissionHelper;

class Role extends BaseModel
{

    protected $table = 'core_roles';

    protected $fillable = [
        'code',
        'name'
    ];

    /**
     * Check Role has Permission
     *
     * @param $permission
     * @return int
     */
    public function hasPermission($permission){
        $value = Cache::rememberForever('role_'.$this->id.'_' . $permission, function () use ($permission) {
            return RolePermission::query()->where([
                'role_id'=>$this->id,
                'permission'=>$permission
            ])->count(['id']);
        });
        return $value;
    }


    /**
     * Find Role by code or id
     * @param $role_id
     * @return self
     */
    public static function find($role_id){
        if(is_integer($role_id)){
            return parent::query()->where('id',$role_id)->first();
        }
        if(is_string($role_id)){
            return parent::query()->where('code',$role_id)->first();
        }
    }

    /**
     * Give permissions to Role
     *
     * @param string|array $permissions
     */
    public function givePermission($permissions = []){
        if(is_string($permissions)) $permissions = [$permissions];

        foreach ($permissions as $item){
            RolePermission::firstOrCreate([
                'role_id'=>$this->id,
                'permission'=>$item
            ]);
        }

        $this->clearCachePermissions($permissions);
    }

    public function syncPermissions($permissions = []){
        if(is_string($permissions)) $permissions = [$permissions];

        $ids = [];
        foreach ($permissions as $item){
            $rp = RolePermission::firstOrCreate([
                'role_id'=>$this->id,
                'permission'=>$item
            ]);

            $ids[] = $rp->id;
        }

        RolePermission::query()->where('role_id',$this->id)->whereNotIn('id',$ids)->delete();

        $this->clearCachePermissions();
    }

    public function clearCachePermissions($permissions = []){
        if(empty($permissions)) $permissions = PermissionHelper::all();

        foreach ($permissions as $p){
            Cache::forget('role_'.$this->id.'_'.$p);
        }
    }

    /**
     * Vendor role: the built-in "vendor" role, or any custom role (e.g. "Event") with the vendor
     * dashboard but not the admin one. Same rule as User::isVendorUser().
     */
    public function isVendorRole(): bool
    {
        if ((int) $this->id === 2 || strtolower((string) $this->code) === 'vendor') {
            return true;
        }

        return $this->hasPermission('dashboard_vendor_access') && !$this->hasPermission('dashboard_access');
    }

    public function permissions(){
        return $this->hasMany(RolePermission::class,'role_id');
    }

    public function plans(){
        return $this->hasMany(Plan::class,'role_id');
    }

    public static function findOrCreate($name){
        return parent::firstOrCreate(['name'=>$name,'code'=>Str::slug($name,'_')]);
    }

    public static function findByName($name){
        return parent::query()->where('name',$name)->first();
    }

    public function users(){
        return $this->hasMany(\App\User::class,'role_id');
    }
}
