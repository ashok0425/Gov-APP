<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The businesses made before there were types are government offices: put
 * every one with no type under "Government", made here if it is not there.
 * Each keeps its own modules; the type starts with all the modules they use
 * between them, so a new government office begins the same way.
 */
return new class extends Migration
{
    public function up()
    {
        $untyped = DB::table('offices')->whereNull('business_type_id');
        if (! $untyped->exists()) {
            return;
        }

        // A government type made by hand already ("Government", "Goverment",
        // "Government office"...) is used rather than a second one.
        $type = DB::table('business_types')->whereRaw('LOWER(name) LIKE ?', ['gov%'])->orderBy('id')->first();

        if (! $type) {
            // An office with no module list has everything, so the type does too.
            $lists = DB::table('offices')->whereNull('business_type_id')->pluck('modules');
            $modules = $lists->contains(fn ($list) => $list === null)
                ? null
                : json_encode($lists->flatMap(fn ($list) => json_decode($list, true) ?: [])->unique()->values()->all());

            $id = DB::table('business_types')->insertGetId([
                'name' => 'Government',
                'icon' => 'fas fa-landmark',
                'description' => 'Government and municipal offices',
                'modules' => $modules,
                'sort' => 0,
                'status' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $id = $type->id;
        }

        DB::table('offices')->whereNull('business_type_id')->update(['business_type_id' => $id]);
    }

    /**
     * Nothing to undo: by then businesses added under Government since are
     * mixed in with these, and the type is in use. Change types on screen.
     */
    public function down()
    {
    }
};
