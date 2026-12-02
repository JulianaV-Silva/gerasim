<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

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
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'dt_cadastro' => 'datetime',
        ];
    }

    public function getAuthPassword(): string
    {
        return $this->pwd_senha;
    }

    public function getAuthPasswordName(): string
    {
        return 'pwd_senha';
    }

    public function ambientesEstudo(): HasMany
    {
        return $this->hasMany(AmbienteEstudo::class, 'id_usuario', 'id_usuario');
    }

    public function disciplinas(): HasMany
    {
        return $this->hasMany(Disciplina::class, 'id_usuario');
    }
}
