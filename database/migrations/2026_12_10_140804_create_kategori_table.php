<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('kategori', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 60);
            $table->string('slug', 50)->unique();
            $table->timestamps();
        });

        $now = now();
        $defaults = [
            'sembako' => 'Sembako',
            'makanan' => 'Makanan',
            'minuman' => 'Minuman',
            'bumbu' => 'Bumbu Dapur',
        ];

        foreach ($defaults as $slug => $nama) {
            DB::table('kategori')->updateOrInsert(
                ['slug' => $slug],
                [
                    'nama' => $nama,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        if (Schema::hasTable('barang')) {
            $existingCategories = DB::table('barang')
                ->whereNotNull('kategori')
                ->where('kategori', '!=', '')
                ->distinct()
                ->pluck('kategori');

            foreach ($existingCategories as $rawCategory) {
                $slug = Str::slug((string) $rawCategory, '-');
                if ($slug === '' || isset($defaults[$slug])) {
                    continue;
                }

                DB::table('kategori')->updateOrInsert(
                    ['slug' => $slug],
                    [
                        'nama' => Str::headline((string) $rawCategory),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kategori');
    }
};
