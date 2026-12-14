<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AliExpressProcurementApp extends Model
{
    public const CONFIGURATION_ID = 1;

    protected $table = 'aliexpress_procurement_apps';

    public $incrementing = false;

    protected $fillable = ['id', 'app_key', 'app_secret'];

    protected $hidden = ['app_secret'];

    public function getConnectionName()
    {
        return parent::getConnectionName() ?? (config('admin.database.connection') ?: config('database.default'));
    }
}
