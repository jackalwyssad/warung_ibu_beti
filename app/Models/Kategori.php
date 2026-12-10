<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kategori extends Model
{
    protected $table = 'kategori';

    protected $fillable = [
        'nama',
        'slug',
    ];

    /**
     * Daftar barang yang termasuk ke dalam kategori ini.
     */
    public function barang(): HasMany
    {
        return $this->hasMany(Barang::class, 'kategori', 'slug');
    }
}
