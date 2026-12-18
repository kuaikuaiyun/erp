<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AliExpressProcurementApp extends Model
{
    public const CONFIGURATION_ID = 1;
    public const DEFAULT_REFERENCE_TAX_RATE = '7.00';
    public const DEFAULT_MEMO_EN = 'Please use neutral packaging. Do not include packing slips, price receipts, promotional materials, coupons, QR codes, store contact details or branded inserts. Do not print this message on any documents sent to the customer. Retain all legally required documents.';
    public const DEFAULT_MEMO_ZH = '请使用中性包装。包裹内请勿放入配货清单、价格单、宣传资料、优惠券、二维码、店铺联系方式或品牌宣传物。请勿将本留言打印在任何随包裹寄给客户的单据上。依法必须提供的文件请正常保留。';

    protected $table = 'aliexpress_procurement_apps';

    public $incrementing = false;

    protected $fillable = ['id', 'app_key', 'app_secret', 'reference_tax_rate', 'order_memo_enabled', 'order_memo_en', 'order_memo_zh'];

    protected $hidden = ['app_secret'];

    protected $casts = ['reference_tax_rate' => 'decimal:2', 'order_memo_enabled' => 'boolean'];

    public function orderMemo(): ?string
    {
        if ($this->order_memo_enabled === false) {
            return null;
        }

        $en = trim($this->order_memo_en ?? self::DEFAULT_MEMO_EN);
        $zh = trim($this->order_memo_zh ?? self::DEFAULT_MEMO_ZH);

        return str_replace(["\r\n", "\r"], "\n", $en."\n\n".$zh);
    }

    public function getConnectionName()
    {
        return parent::getConnectionName() ?? (config('admin.database.connection') ?: config('database.default'));
    }
}
