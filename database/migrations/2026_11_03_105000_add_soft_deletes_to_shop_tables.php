<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shop tables made since: soft deletes too. Nothing a person deletes is wiped: the row is marked deleted (deleted_at)
 * and drops out of every screen and report, but stays in the database and
 * in its backups.
 */
return new class extends Migration
{
    public const TABLES = [
        'invoices', 'payments', 'parties', 'account_items', 'account_categories', 'stock_products', 'stock_moves',
        'product_returns', 'vouchers', 'ledger_accounts', 'workers', 'staff_leaves', 'minutes', 'advances',
        'register_entries', 'invoice_attachments', 'banners', 'notices', 'pages', 'organizations', 'categories',
        'attachments', 'testimonials', 'users', 'offices',
    ];

    public function up()
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'deleted_at')) {
                Schema::table($name, fn (Blueprint $table) => $table->softDeletes());
            }
        }
    }

    public function down()
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'deleted_at')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropSoftDeletes());
            }
        }
    }
};
