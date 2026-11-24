<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Translators get accounts of the tool's own, kept beside the texts instead of
 * in the application's users table. Grants now belong to these accounts, and
 * the change log tells an application user from a translator account.
 */
return new class extends Migration
{

    public function getConnection()
    {
        return config('translation-manager.connection');
    }

    public function up()
    {
        $schema = Schema::connection($this->getConnection());

        if (!$schema->hasTable('tm_accounts')) {
            $schema->create('tm_accounts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name');
                $table->string('username', 100)->unique();
                $table->string('password');
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if ($schema->hasColumn('tm_grants', 'user_id')) {
            // Old grants name application users, who can no longer be translators.
            DB::connection($this->getConnection())->table('tm_grants')->delete();
            $schema->table('tm_grants', function (Blueprint $table) {
                $table->dropUnique(['user_id']);
                $table->renameColumn('user_id', 'account_id');
            });
            $schema->table('tm_grants', function (Blueprint $table) {
                $table->unique('account_id');
            });
        }

        if (!$schema->hasColumn('tm_changes', 'user_type')) {
            $schema->table('tm_changes', function (Blueprint $table) {
                $table->string('user_type', 16)->nullable()->after('user_id');
            });
            DB::connection($this->getConnection())->table('tm_changes')->whereNotNull('user_id')->update(['user_type' => 'user']);
        }

        if (!$schema->hasColumn('tm_translations', 'changed_by_type')) {
            $schema->table('tm_translations', function (Blueprint $table) {
                $table->string('changed_by_type', 16)->nullable()->after('changed_by');
            });
            DB::connection($this->getConnection())->table('tm_translations')->whereNotNull('changed_by')->update(['changed_by_type' => 'user']);
        }
    }

    public function down()
    {
        $schema = Schema::connection($this->getConnection());

        $schema->table('tm_translations', fn (Blueprint $table) => $table->dropColumn('changed_by_type'));
        $schema->table('tm_changes', fn (Blueprint $table) => $table->dropColumn('user_type'));

        DB::connection($this->getConnection())->table('tm_grants')->delete();
        $schema->table('tm_grants', function (Blueprint $table) {
            $table->dropUnique(['account_id']);
            $table->renameColumn('account_id', 'user_id');
        });
        $schema->table('tm_grants', fn (Blueprint $table) => $table->unique('user_id'));

        $schema->dropIfExists('tm_accounts');
    }

};
