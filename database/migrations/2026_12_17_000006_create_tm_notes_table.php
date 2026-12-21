<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The notes people leave for themselves and for each other: on a file, on a
 * key, or on the text of a key in one language. They are kept apart from the
 * texts, because they never reach a lang file.
 */
return new class extends Migration
{

    public function getConnection()
    {
        return config('translation-tool.connection');
    }

    public function up()
    {
        if (Schema::connection($this->getConnection())->hasTable('tm_notes')) {
            return;
        }

        Schema::connection($this->getConnection())->create('tm_notes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('app', 16);
            // The same collations as the texts: keys that differ only by case are different keys.
            $table->string('group', 100)->collation('utf8mb4_bin');
            // No key: a note on the file. No language: a note on the key in every language.
            $table->string('key', 255)->collation('utf8mb4_bin')->nullable();
            $table->string('locale', 16)->collation('utf8mb4_bin')->nullable();
            $table->text('body');
            // The name is stored too: the users table can be replaced by a dump.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_type', 16)->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();

            $table->index(['app', 'group', 'key'], 'tm_notes_key_index');
        });
    }

    public function down()
    {
        Schema::connection($this->getConnection())->dropIfExists('tm_notes');
    }

};
