<?php
use Illuminate\Database\Migrations\Migration; use Illuminate\Database\Schema\Blueprint; use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{$c=config('admin.database.connection')?:config('database.default');$s=Schema::connection($c);$d=DB::connection($c);
  if(!$s->hasTable('assistant_advertising_accounts'))$s->create('assistant_advertising_accounts',function(Blueprint $t){$t->id();$t->unsignedBigInteger('assistant_department_id')->index();$t->unsignedBigInteger('advertising_agency_id')->nullable()->index();$t->unsignedBigInteger('advertising_media_id')->nullable()->index();$t->string('agency',100);$t->string('media',100);$t->string('account_name',191);$t->string('account_number',191);$t->unsignedBigInteger('assistant_domain_store_id')->nullable()->index();$t->string('store_domain',255)->nullable();$t->string('timezone',20)->default('-08:00');$t->boolean('is_enabled')->default(true)->index();$t->timestamps();$t->unique(['assistant_department_id','account_number'],'assistant_ad_accounts_department_number_unique');});
  if($s->hasTable('fashion_ad_spend_entries')&&!$s->hasColumn('fashion_ad_spend_entries','timezone'))$s->table('fashion_ad_spend_entries',fn(Blueprint $t)=>$t->string('timezone',20)->default('-08:00')->after('store_domain'));
  if($s->hasTable('fashion_ad_spend_entries')&&$s->hasTable('fashion_advertising_reports')&&$s->hasTable('assistant_advertising_agencies')&&$s->hasTable('assistant_advertising_media')){
   // A shared agency name is not evidence that another assistant department owns this account.
   $owners = app(\App\Portals\Assistant\AssistantStoreOwnerService::class);
   $pairs = $d->table('assistant_advertising_agencies as a')
    ->join('assistant_advertising_media as m','m.id','=','a.advertising_media_id')
    ->whereColumn('a.assistant_department_id', 'm.assistant_department_id')
    ->get(['a.id','a.assistant_department_id','a.advertising_media_id','a.name','m.name as media']);
   $key = fn($agency, $media) => mb_strtolower(trim($agency)).'|'.mb_strtolower(trim($media));
   foreach ($pairs->groupBy('assistant_department_id') as $department => $options) {
    $ids = $owners->operationIdsForAssistantDepartment($department);
    if (!$ids) continue;
    $options = $options->groupBy(fn($option) => $key($option->name, $option->media));
    $reports = \App\Models\FashionAdvertisingReport::query()
     ->where('status', 'approved')
     ->whereIn('project_code', array_keys(\App\Portals\Fashion\OperationProjectCatalog::all()))
     ->whereHas('submitter.departments', fn($query) => $query->whereIn('admin_roles.id', $ids))
     ->select('id');
    $rows = $d->table('fashion_ad_spend_entries')->whereIn('fashion_advertising_report_id', $reports)
     ->where('account_number', '!=', '')->orderByDesc('id')
     ->get(['agency','media','account_name','account_number','assistant_domain_store_id','store_domain'])
     ->groupBy(fn($row) => trim($row->account_number));
    foreach ($rows as $entries) {
     if ($entries->map(fn($row) => $key($row->agency, $row->media))->unique()->count() !== 1) continue;
     $r = $entries->first();
     $matches = $options->get($key($r->agency, $r->media));
     if (!$matches || $matches->count() !== 1) continue;
     $agency = $matches->first();
     $d->table('assistant_advertising_accounts')->updateOrInsert(
      ['assistant_department_id'=>$department,'account_number'=>trim($r->account_number)],
      ['advertising_agency_id'=>$agency->id,'advertising_media_id'=>$agency->advertising_media_id,
       'agency'=>trim($r->agency),'media'=>trim($r->media),'account_name'=>trim($r->account_name),
       'assistant_domain_store_id'=>$r->assistant_domain_store_id,'store_domain'=>$r->store_domain,
       'timezone'=>'-08:00','is_enabled'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
   }
  }
  if($s->hasTable('portals')&&$s->hasTable('portal_menus')){$pid=$d->table('portals')->where('code','zhuli')->value('id');$parent=$pid?$d->table('portal_menus')->where(['portal_id'=>$pid,'code'=>'assistant_advertising_info'])->value('id'):null;if($parent)$d->table('portal_menus')->updateOrInsert(['portal_id'=>$pid,'code'=>'assistant_advertising_accounts'],['parent_id'=>$parent,'title'=>'广告账号','title_key'=>'','path'=>'/advertising-accounts','icon'=>'fa-id-card-o','sort'=>30,'is_enabled'=>1,'updated_at'=>now(),'created_at'=>now()]);}
 }
 public function down():void{$c=config('admin.database.connection')?:config('database.default');$s=Schema::connection($c);$d=DB::connection($c);if($s->hasTable('fashion_ad_spend_entries')&&$s->hasColumn('fashion_ad_spend_entries','timezone'))$s->table('fashion_ad_spend_entries',fn(Blueprint $t)=>$t->dropColumn('timezone'));$s->dropIfExists('assistant_advertising_accounts');if($s->hasTable('portals')&&$s->hasTable('portal_menus')){$pid=$d->table('portals')->where('code','zhuli')->value('id');if($pid)$d->table('portal_menus')->where(['portal_id'=>$pid,'code'=>'assistant_advertising_accounts'])->delete();}}
};
