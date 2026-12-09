<?php

declare(strict_types=1);

use App\Services\PlayerInnoDBConversion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction=false;

    public function up(): void
    {
        $receipt=app(PlayerInnoDBConversion::class)->run(DB::connection());
        if ($receipt['state']==='converted') {
            echo json_encode($receipt,JSON_THROW_ON_ERROR).PHP_EOL;
        }
    }

    public function down(): void
    {
        // Forward-only: never restore nontransactional storage or drop data.
    }
};
