<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);

        if (! $schema->hasTable('ai_product_placement_trackings')) {
            $schema->create('ai_product_placement_trackings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('publication_id')->nullable()->unique();
                $table->unsignedBigInteger('aikaipin_product_id')->index();
                $table->unsignedBigInteger('assistant_domain_store_id')->index();
                $table->unsignedInteger('operator_id')->index();
                $table->string('operator_name', 100)->nullable();
                $table->string('status', 20)->default('unknown')->index();
                $table->text('status_reason')->nullable();
                $table->date('started_on')->nullable();
                $table->date('ended_on')->nullable();
                $table->timestamp('listed_at')->nullable()->index();
                $table->timestamps();
                $table->unique(['aikaipin_product_id', 'operator_id', 'assistant_domain_store_id'], 'ai_placement_product_operator_store_uq');
                $table->index(['operator_id', 'status', 'updated_at'], 'ai_placement_operator_status_idx');
            });
        }

        if (! $schema->hasTable('ai_product_placement_snapshots')) {
            $schema->create('ai_product_placement_snapshots', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tracking_id')->index();
                $table->string('status', 20)->index();
                $table->text('status_reason')->nullable();
                $table->date('started_on')->nullable();
                $table->date('ended_on')->nullable();
                $table->date('data_cutoff_on')->nullable()->index();
                $table->text('remark')->nullable();
                $table->unsignedInteger('created_by')->index();
                $table->string('created_by_name', 100)->nullable();
                $table->timestamps();
                $table->index(['tracking_id', 'id'], 'ai_placement_snapshot_latest_idx');
            });
        }

        if (! $schema->hasTable('ai_product_placement_snapshot_metrics')) {
            $schema->create('ai_product_placement_snapshot_metrics', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('snapshot_id')->index();
                $table->string('platform', 32);
                $table->string('currency', 10);
                $table->decimal('actual_spend', 16, 2);
                $table->unsignedInteger('orders');
                $table->decimal('roi', 12, 4)->nullable();
                $table->unsignedBigInteger('material_video_id')->nullable()->index();
                $table->string('material_name', 255)->nullable();
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();
                $table->index(['snapshot_id', 'sort'], 'ai_placement_metric_sort_idx');
            });
        }

        if ($schema->hasTable('ai_product_shopify_publications')) {
            $db = DB::connection($connection);
            $db->table('ai_product_shopify_publications')
                ->where('status', 'success')->whereNotNull('published_at')
                ->selectRaw('MIN(id) AS publication_id, aikaipin_product_id, assistant_domain_store_id, published_by AS operator_id, MAX(published_by_name) AS operator_name, MIN(published_at) AS listed_at, MIN(created_at) AS created_at, MAX(updated_at) AS updated_at')
                ->groupBy('aikaipin_product_id', 'published_by', 'assistant_domain_store_id')
                ->orderBy('publication_id')->chunk(500, function ($rows) use ($db): void {
                    foreach ($rows as $row) {
                        $db->table('ai_product_placement_trackings')->updateOrInsert([
                            'aikaipin_product_id' => $row->aikaipin_product_id,
                            'operator_id' => $row->operator_id,
                            'assistant_domain_store_id' => $row->assistant_domain_store_id,
                        ], [
                            'publication_id' => $row->publication_id, 'operator_name' => $row->operator_name,
                            'status' => 'unknown', 'listed_at' => $row->listed_at,
                            'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        $schema->dropIfExists('ai_product_placement_snapshot_metrics');
        $schema->dropIfExists('ai_product_placement_snapshots');
        $schema->dropIfExists('ai_product_placement_trackings');
    }
};
