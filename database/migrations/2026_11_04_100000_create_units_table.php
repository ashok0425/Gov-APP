<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each office keeps its own list of units (kg, packet, bottle...), picked
 * on products and items. Every office starts with the usual ones plus any
 * unit its products and items already use.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->string('name', 30);
            $table->timestamps();
            $table->softDeletes();
        });

        $now = now();
        foreach (DB::table('offices')->pluck('id') as $office) {
            $used = DB::table('stock_products')->where('office_id', $office)->pluck('unit')
                ->merge(DB::table('account_items')->where('office_id', $office)->pluck('unit'));

            collect(\App\Models\Unit::DEFAULTS)->merge($used)
                ->map(fn ($name) => trim((string) $name))->filter()
                ->unique(fn ($name) => mb_strtolower($name))
                ->each(fn ($name) => DB::table('units')->insert([
                    'office_id' => $office, 'name' => $name, 'created_at' => $now, 'updated_at' => $now,
                ]));
        }
    }

    public function down()
    {
        Schema::dropIfExists('units');
    }
};
