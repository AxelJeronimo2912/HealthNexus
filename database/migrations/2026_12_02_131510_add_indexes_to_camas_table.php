<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
{
    Schema::table('camas', function (Blueprint $table) {
        $table->index('estado');
        $table->index(['area', 'piso', 'codigo']);
    });
    
    Schema::table('cama_paciente', function (Blueprint $table) {
        $table->index(['cama_id', 'activa']);
    });
}

public function down()
{
    Schema::table('camas', function (Blueprint $table) {
        $table->dropIndex(['estado']);
        $table->dropIndex(['area', 'piso', 'codigo']);
    });
    
    Schema::table('cama_paciente', function (Blueprint $table) {
        $table->dropIndex(['cama_id', 'activa']);
    });
}
};
