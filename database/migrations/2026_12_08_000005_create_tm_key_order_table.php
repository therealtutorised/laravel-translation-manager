<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The order admins give a file's keys by hand. A key has one place for every
 * language, so it is kept apart from the texts, which have a row per language.
 */
return new class extends Migration
{

    public function getConnection()
    {
        return config('translation-tool.connection');
    }

    public function up()
    {
        if (Schema::connection($this->getConnection())->hasTable('tm_key_order')) {
            return;
        }

        Schema::connection($this->getConnection())->create('tm_key_order', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('app', 16);
            // The same collation as the texts: keys that differ only by case are different keys.
            $table->string('group', 100)->collation('utf8mb4_bin');
            $table->string('key', 255)->collation('utf8mb4_bin');
            $table->unsignedInteger('position');

            $table->unique(['app', 'group', 'key'], 'tm_key_order_key_unique');
        });
    }

    public function down()
    {
        Schema::connection($this->getConnection())->dropIfExists('tm_key_order');
    }

};
