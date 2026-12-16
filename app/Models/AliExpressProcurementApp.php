<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AliExpressProcurementApp extends Model
{
    public const CONFIGURATION_ID = 1;
    public const DEFAULT_REFERENCE_TAX_RATE = '7.00';

    protected $table = 'aliexpress_procurement_apps';

    public $incrementing = false;

    protected $fillable = ['id', 'app_key', 'app_secret', 'reference_tax_rate'];

    protected $hidden = ['app_secret'];

    protected $casts = ['reference_tax_rate' => 'decimal:2'];

    public function getConnectionName()
    {
        return parent::getConnectionName() ?? (config('admin.database.connection') ?: config('database.default'));
    }
}
