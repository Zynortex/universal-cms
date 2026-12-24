<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Runs when the module is enabled or updated from a zip. Start the name of a table with the name of the module:
 * the database may be shared with other modules and even other sites.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('title');
            $table->decimal('price', 12, 2);
            $table->text('note')->nullable();
            $table->boolean('visible')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['visible', 'position']);
        });
    }

    /** Runs when the owner uninstalls the module. Switching it off keeps the data. */
    public function down(): void
    {
        Schema::dropIfExists('price_list_items');
    }
};
