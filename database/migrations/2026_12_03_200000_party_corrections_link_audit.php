<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The change history of a customer / supplier shows why each change was
 * made and who asked and approved it. The reason lives on the correction;
 * this ties it to the audit line of the change it produced. A change an
 * approver saved straight away (with its reason) is kept as a "direct"
 * correction, so it is in the history but not in the request list.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('party_corrections')) {
            return;
        }
        Schema::table('party_corrections', function (Blueprint $table) {
            if (! Schema::hasColumn('party_corrections', 'audit_log_id')) {
                $table->foreignId('audit_log_id')->nullable()->index();
            }
            if (! Schema::hasColumn('party_corrections', 'direct')) {
                $table->boolean('direct')->default(false);
            }
        });
    }

    public function down()
    {
        if (Schema::hasTable('party_corrections')) {
            Schema::table('party_corrections', function (Blueprint $table) {
                $table->dropColumn(['audit_log_id', 'direct']);
            });
        }
    }
};
