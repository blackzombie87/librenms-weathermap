<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weathermap_maps', function (Blueprint $table) {
            $table->id();
            $table->string('configfile')->unique();
            $table->string('titlecache')->nullable();
            $table->boolean('active')->default(true);
            $table->integer('sortorder')->default(0);
            $table->timestamp('last_rendered_at')->nullable();
            $table->float('render_duration')->nullable();
            $table->integer('warncount')->default(0);
            $table->string('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weathermap_maps');
    }
};
