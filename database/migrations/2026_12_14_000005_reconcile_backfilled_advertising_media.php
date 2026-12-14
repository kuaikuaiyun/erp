<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    public function up(): void
    {
        if (Artisan::call('advertising:repair-account-media', ['--apply' => true]) !== 0) {
            throw new RuntimeException(Artisan::output());
        }
        logger()->info('广告账号历史社媒核对', ['result' => Artisan::output()]);
    }

    public function down(): void
    {
        // Do not overwrite subsequent manual edits. Pre-change rows are in advertising-repairs/.
    }
};
