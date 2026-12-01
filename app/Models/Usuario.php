<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Usuario extends Authenticatable
{
    protected $table = 'tb_usuario';
    protected $primaryKey = 'id_usuario';
    public $timestamps = false;

    protected $fillable = [
        'nm_usuario',
        'nm_email',
        'pwd_senha',
        'dt_cadastro',
    ];

    protected $hidden = [
        'pwd_senha',
    ];

    public function getAuthPassword(): string
    {
        return $this->pwd_senha;
    }

    public function ambientesEstudo(): HasMany
    {
        return $this->hasMany(AmbienteEstudo::class, 'id_usuario', 'id_usuario');
    }
}