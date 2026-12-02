<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_usuario', function (Blueprint $table) {
            $table->string('pwd_senha', 255)->change();
            $table->rememberToken()->after('pwd_senha');
        });
    }

    public function down(): void
    {
        Schema::table('tb_usuario', function (Blueprint $table) {
            $table->dropRememberToken();
            $table->string('pwd_senha', 40)->change();
        });
    }
};