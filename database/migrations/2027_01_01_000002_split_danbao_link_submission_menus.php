<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up(): void {
  $db=DB::connection(config('admin.database.connection') ?: config('database.default')); $now=now();
  $items=[
   ['danbao-general','danbao_general_placement_link_submissions','新增产品投放链接提报','/danbao-general/placement-link-submissions','fa-plus-square',4],
   ['danbao-general','danbao_general_existing_product_link_submissions','已有产品投放链接提报','/danbao-general/existing-product-link-submissions','fa-link',5],
   ['danbao-review','danbao_review_placement_link_reviews','新增产品投放链接审核','/danbao-review/placement-link-reviews','fa-gavel',10],
   ['danbao-review','danbao_review_existing_product_link_reviews','已有产品投放链接审核','/danbao-review/placement-link-reviews?submission_type=existing','fa-link',11],
  ];
  foreach($items as [$portal,$code,$title,$path,$icon,$sort]){ $pid=$db->table('portals')->where('code',$portal)->value('id'); if(!$pid) continue; $v=['parent_id'=>0,'title'=>$title,'title_key'=>'','path'=>$path,'icon'=>$icon,'sort'=>$sort,'is_enabled'=>1,'updated_at'=>$now]; $id=$db->table('portal_menus')->where(['portal_id'=>$pid,'code'=>$code])->value('id'); $id?$db->table('portal_menus')->where('id',$id)->update($v):$db->table('portal_menus')->insert(['portal_id'=>$pid,'code'=>$code,...$v,'created_at'=>$now]); }
 }
 public function down(): void { $db=DB::connection(config('admin.database.connection') ?: config('database.default')); $db->table('portal_menus')->whereIn('code',['danbao_general_existing_product_link_submissions','danbao_review_existing_product_link_reviews'])->delete(); }
};
