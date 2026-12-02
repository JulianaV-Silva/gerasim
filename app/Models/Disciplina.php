<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Disciplina extends Model
{
    protected $table = 'tb_disciplina';

    protected $primaryKey = 'id_disciplina';

    public $timestamps = false;

    protected $fillable = ['nm_disciplina', 'ds_descricao'];

    public function materiais(): HasMany
    {
        return $this->hasMany(Material::class, 'id_disciplina');
    }
}
