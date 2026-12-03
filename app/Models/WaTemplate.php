<?php

namespace App\Models;

use App\Traits\CatatAktivitas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class WaTemplate extends Model
{
    use CatatAktivitas;
    use HasUuids;

    public const CACHE_KEY = 'wa_templates_map';

    protected $table = 'wa_templates';

    protected $fillable = [
        'kode',
        'nama',
        'kategori',
        'tipe',
        'deskripsi',
        'konten',
        'variabel_tersedia',
        'is_system',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'variabel_tersedia' => 'array',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (): void {
            static::clearTemplateCache();
        });

        static::deleted(function (): void {
            static::clearTemplateCache();
        });
    }

    public static function clearTemplateCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function scopePesan(Builder $query): Builder
    {
        return $query->where('tipe', 'pesan');
    }

    public function scopeKomponen(Builder $query): Builder
    {
        return $query->where('tipe', 'komponen');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Ambil seluruh template ter-cache yang dipetakan berdasarkan kode.
     *
     * @return Collection<string, self>
     */
    public static function getCachedMap(): Collection
    {
        try {
            if (! Schema::hasTable((new self)->getTable())) {
                return collect();
            }

            return Cache::rememberForever(self::CACHE_KEY, function (): Collection {
                return self::query()->get()->keyBy('kode');
            });
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * Pastikan semua template bawaan dari config('whatsapp.template_defaults') ada di database.
     * Tidak menimpa template yang sudah pernah disunting oleh admin.
     */
    public static function ensureDefaultsExist(): int
    {
        $defaults = config('whatsapp.template_defaults', []);
        if (! is_array($defaults) || empty($defaults)) {
            return 0;
        }

        $existingKodes = self::query()->pluck('kode')->flip();
        $created = 0;

        foreach ($defaults as $kode => $meta) {
            if ($existingKodes->has($kode)) {
                continue;
            }

            self::create([
                'kode' => $kode,
                'nama' => $meta['nama'] ?? $kode,
                'kategori' => $meta['kategori'] ?? 'umum',
                'tipe' => $meta['tipe'] ?? (str_starts_with($kode, 'komponen.') ? 'komponen' : 'pesan'),
                'deskripsi' => $meta['deskripsi'] ?? null,
                'konten' => $meta['konten'] ?? '',
                'variabel_tersedia' => $meta['variabel_tersedia'] ?? [],
                'is_system' => true,
                'is_active' => true,
            ]);

            $created++;
        }

        if ($created > 0) {
            static::clearTemplateCache();
        }

        return $created;
    }

    /**
     * Kembalikan konten template ini ke nilai bawaan dari config.
     */
    public function resetToDefault(): bool
    {
        $defaults = config('whatsapp.template_defaults', []);
        $default = $defaults[$this->kode] ?? null;

        if (! is_array($default)) {
            return false;
        }

        $this->update([
            'konten' => $default['konten'] ?? $this->konten,
            'deskripsi' => $default['deskripsi'] ?? $this->deskripsi,
            'variabel_tersedia' => $default['variabel_tersedia'] ?? $this->variabel_tersedia,
            'is_active' => true,
        ]);

        return true;
    }

    public function hasDefaultDefinition(): bool
    {
        $defaults = config('whatsapp.template_defaults', []);

        return is_array($defaults[$this->kode] ?? null);
    }

    /**
     * Daftar placeholder global standar yang tersedia di editor.
     *
     * @return array<string, array<string, string>>
     */
    public static function availablePlaceholders(): array
    {
        return [
            'Siswa & Lembaga' => [
                'siswa.nama' => 'Nama lengkap siswa',
                'siswa.nis' => 'Nomor Induk Siswa',
                'siswa.kelas' => 'Nama kelas siswa',
                'lembaga' => 'Nama lengkap lembaga',
                'lembaga.singkatan' => 'Singkatan lembaga (SDI/SMPI)',
                'kontak.nama' => 'Nama kontak TU lembaga',
                'kontak.telp' => 'Telepon lembaga',
                'tanggal' => 'Tanggal hari ini',
                'tahun' => 'Tahun berjalan',
            ],
            'Tagihan' => [
                'tagihan.keterangan' => 'Nama/keterangan tagihan tunggal',
                'tagihan.jumlah' => 'Nominal tagihan tunggal (Rp)',
                'tagihan.rincian' => 'Daftar rincian banyak tagihan',
                'tagihan.total' => 'Total nominal seluruh tagihan (Rp)',
                'tagihan.status' => 'Status tagihan (LUNAS / Belum Lunas)',
            ],
            'Tabungan & Akses' => [
                'tabungan.potongan' => 'Nominal potongan admin tabungan (Rp)',
                'tabungan.rincian' => 'Daftar rincian rekening tabungan',
                'tabungan.total' => 'Total seluruh saldo tabungan (Rp)',
                'magic_link' => 'URL login otomatis siswa',
            ],
        ];
    }
}
