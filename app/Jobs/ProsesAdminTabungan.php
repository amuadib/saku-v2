<?php

namespace App\Jobs;

use App\Models\Kas;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\Tabungan;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\WhatsappService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProsesAdminTabungan implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     *
     * @param  string|null  $user_id  User ID petugas/sistem yang mengeksekusi
     * @param  int|null  $tahun  Tahun pemotongan (default: tahun berjalan)
     * @param  bool  $force  Paksa proses meskipun tahun ini sudah pernah dicatat
     * @param  int|null  $lembaga_id  Opsional: batasi eksekusi hanya untuk lembaga tertentu
     */
    public function __construct(
        public ?string $user_id = null,
        public ?int $tahun = null,
        public bool $force = false,
        public ?int $lembaga_id = null
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $tahun = $this->tahun ?: (int) date('Y');
        $configs = $this->resolveLembagaConfigs();

        if ($this->lembaga_id !== null) {
            $configs = isset($configs[$this->lembaga_id])
                ? [$this->lembaga_id => $configs[$this->lembaga_id]]
                : [];
        }

        if (empty($configs)) {
            Log::info("ProsesAdminTabungan: Tidak ada konfigurasi lembaga yang aktif untuk pemotongan tahun {$tahun}.");

            return;
        }

        $userId = $this->resolveUserId();
        $pesan = [];
        $totalDiproses = 0;
        $totalNominal = 0;
        $lembagaDiproses = [];

        foreach ($configs as $lembagaId => $cfg) {
            if (! $this->force && ! $cfg['aktif']) {
                continue;
            }

            if (! $this->force && $tahun === (int) date('Y') && (int) date('n') < $cfg['bulan_eksekusi']) {
                Log::info("ProsesAdminTabungan: Lembaga #{$lembagaId} belum memasuki bulan eksekusi ({$cfg['bulan_eksekusi']}) untuk tahun {$tahun}.");

                continue;
            }

            if (! $this->force && $this->sudahDiprosesTahunIni($tahun, $lembagaId)) {
                Log::info("ProsesAdminTabungan: Pemotongan administrasi tabungan lembaga #{$lembagaId} tahun {$tahun} sudah pernah diproses. Melewati eksekusi.");

                continue;
            }

            $kasPotonganId = $cfg['kas_admin_id'];
            $potongan = (int) $cfg['jumlah_per_tahun'];
            $saldoMinimal = (int) $cfg['min_saldo_tidak_kena_admin'];

            if (empty($kasPotonganId) || ! Kas::where('id', $kasPotonganId)->exists()) {
                Log::warning("ProsesAdminTabungan: Lembaga #{$lembagaId} tidak memiliki kas penampung potongan yang valid. Melewati lembaga ini.");

                continue;
            }

            if ($potongan <= 0) {
                Log::warning("ProsesAdminTabungan: Nominal potongan lembaga #{$lembagaId} <= 0. Melewati lembaga ini.");

                continue;
            }

            $siswas = Siswa::where('status', 1)
                ->where('lembaga_id', $lembagaId)
                ->with(['tabungan.kas', 'kelas'])
                ->get();

            $lembagaCount = 0;
            $lembagaNominal = 0;

            foreach ($siswas as $s) {
                if (! $s->tabungan || $s->tabungan->isEmpty()) {
                    continue;
                }

                $totalTabungan = 0;
                $rincian = '';
                $tabunganTidakKenaAdmin = 0;
                $no = 0;

                foreach ($s->tabungan as $t) {
                    $no++;
                    $keteranganPotongan = '';

                    // Cek apakah tabungan ini sudah pernah dipotong admin pada tahun yang sama (format baru ADM maupun format lama KTB)
                    $alreadyCharged = Transaksi::where('transable_type', Tabungan::class)
                        ->where('transable_id', $t->id)
                        ->where(function ($query) use ($tahun) {
                            $query->where('kode', 'like', "ADM{$tahun}%")
                                ->orWhere(function ($legacy) use ($tahun) {
                                    $legacy->whereYear('created_at', $tahun)
                                        ->where('kode', 'like', 'KTB%')
                                        ->where('keterangan', 'like', '%Administrasi%');
                                });
                        })
                        ->exists();

                    if ($t->saldo > $saldoMinimal && ! $alreadyCharged) {
                        $this->prosesTransaksi($kasPotonganId, $t, $potongan, $tahun, $userId);
                        $saldoAkhir = (float) $t->saldo;
                        $totalDiproses++;
                        $totalNominal += $potongan;
                        $lembagaCount++;
                        $lembagaNominal += $potongan;
                    } else {
                        $saldoAkhir = (float) $t->saldo;
                        $tabunganTidakKenaAdmin++;
                        $keteranganPotongan = $alreadyCharged ? ' (sudah dipotong tahun ini)' : ' (tidak dikenakan potongan)';
                    }

                    $kasNama = $t->kas?->nama ?? 'Kas Tabungan';
                    $rincian .= $no.'. '.$kasNama.'. Saldo Rp '.number_format($saldoAkhir, 0, ',', '.').$keteranganPotongan.PHP_EOL;
                    $totalTabungan += $saldoAkhir;
                }

                // Kirim pesan WA HANYA jika ada tabungan yang kena potongan
                if ($tabunganTidakKenaAdmin !== $no) {
                    $nomorTujuan = env('APP_ENV') === 'local' ? env('WHATSAPP_TEST_NUMBER') : (string) $s->telepon;
                    $teksPesan = $this->generatePesan($s, $rincian, $totalTabungan, $potongan);
                    if (! empty($nomorTujuan) && $teksPesan !== '') {
                        $pesan[] = [
                            'name' => $s->nama,
                            'number' => $nomorTujuan,
                            'message' => $teksPesan,
                            'sessionId' => WhatsappService::getSessionId($s),
                        ];
                    }
                }
            }

            $lembagaDiproses[$lembagaId] = [
                'lembaga_id' => $lembagaId,
                'kas_admin_id' => $kasPotonganId,
                'tanggal_eksekusi' => now()->toDateTimeString(),
                'total_rekening' => $lembagaCount,
                'total_nominal' => $lembagaNominal,
                'user_id' => $userId,
            ];
        }

        if (empty($lembagaDiproses)) {
            Log::info("ProsesAdminTabungan: Tidak ada lembaga yang memenuhi syarat pemotongan pada tahun {$tahun}.");

            return;
        }

        // Tandai lembaga yang selesai diproses pada tahun ini
        $this->tandaiTahunSelesai($tahun, $totalDiproses, $totalNominal, $userId, $lembagaDiproses);

        // Kirim WhatsApp jika ada pesan
        if (! empty($pesan)) {
            WhatsappService::kirimWa(kumpulan_pesan: $pesan);
        }

        Log::info("ProsesAdminTabungan: Selesai memproses pemotongan tahun {$tahun}. {$totalDiproses} rekening dipotong dengan total Rp ".number_format($totalNominal, 0, ',', '.'));
    }

    /**
     * Normalisasi konfigurasi potongan menjadi peta per lembaga_id.
     * Mendukung format baru `per_lembaga` serta format lama (flat config).
     *
     * @return array<int, array{aktif: bool, kas_admin_id: ?string, min_saldo_tidak_kena_admin: int, jumlah_per_tahun: int, bulan_eksekusi: int}>
     */
    public function resolveLembagaConfigs(): array
    {
        $potonganCfg = config('custom.tabungan.potongan', []);
        $perLembaga = $potonganCfg['per_lembaga'] ?? [];
        $result = [];

        if (is_array($perLembaga) && ! empty($perLembaga)) {
            foreach ($perLembaga as $id => $cfg) {
                if (! is_array($cfg)) {
                    continue;
                }

                $lembagaId = (int) $id;
                $result[$lembagaId] = [
                    'aktif' => (bool) ($cfg['aktif'] ?? false),
                    'kas_admin_id' => ! empty($cfg['kas_admin_id']) ? (string) $cfg['kas_admin_id'] : null,
                    'min_saldo_tidak_kena_admin' => (int) ($cfg['min_saldo_tidak_kena_admin'] ?? 50000),
                    'jumlah_per_tahun' => (int) ($cfg['jumlah_per_tahun'] ?? 10000),
                    'bulan_eksekusi' => max(1, min(12, (int) ($cfg['bulan_eksekusi'] ?? 1))),
                ];
            }

            return $result;
        }

        // Fallback format lama (flat config) untuk kompatibilitas mundur dan unit test
        $globalAktif = (bool) ($potonganCfg['aktif'] ?? true);
        $lembagaIds = $potonganCfg['lembaga'] ?? [1, 2];
        $kasAdminId = ! empty($potonganCfg['kas_admin_id']) ? (string) $potonganCfg['kas_admin_id'] : null;
        $minSaldo = (int) ($potonganCfg['min_saldo_tidak_kena_admin'] ?? 50000);
        $jumlah = (int) ($potonganCfg['jumlah_per_tahun'] ?? 10000);
        $bulan = max(1, min(12, (int) ($potonganCfg['bulan_eksekusi'] ?? 1)));

        foreach ((array) $lembagaIds as $id) {
            $lembagaId = (int) $id;
            $result[$lembagaId] = [
                'aktif' => $globalAktif,
                'kas_admin_id' => $kasAdminId,
                'min_saldo_tidak_kena_admin' => $minSaldo,
                'jumlah_per_tahun' => $jumlah,
                'bulan_eksekusi' => $bulan,
            ];
        }

        return $result;
    }

    /**
     * Daftar ID lembaga yang memenuhi syarat dipotong saat ini (untuk lazy trigger / command).
     *
     * @return array<int, int>
     */
    public function getEligibleLembagaIds(int $tahun, bool $includeFutureMonthCheck = false): array
    {
        $configs = $this->resolveLembagaConfigs();
        $currentMonth = (int) date('n');
        $eligible = [];

        foreach ($configs as $lembagaId => $cfg) {
            if (! $cfg['aktif'] || empty($cfg['kas_admin_id']) || $cfg['jumlah_per_tahun'] <= 0) {
                continue;
            }

            if ($this->sudahDiprosesTahunIni($tahun, $lembagaId)) {
                continue;
            }

            if ($includeFutureMonthCheck) {
                $eligible[] = $lembagaId;

                continue;
            }

            if ($tahun !== (int) date('Y') || $currentMonth >= $cfg['bulan_eksekusi']) {
                $eligible[] = $lembagaId;
            }
        }

        return $eligible;
    }

    /**
     * Cek secara instan apakah pemotongan tahun ini sudah pernah dieksekusi (global atau per lembaga).
     */
    public function sudahDiprosesTahunIni(int $tahun, ?int $lembagaId = null): bool
    {
        $setting = Setting::where('key', 'tabungan_admin_'.$tahun)->first();

        if ($setting) {
            $payload = is_array($setting->payload) ? $setting->payload : [];

            if ($lembagaId === null) {
                // Jika mode per lembaga masih ada lembaga aktif yg belum dijalankan dan belum masuk masa penanda lama,
                // tetap anggap sudah diproses bila tidak ada lagi lembaga aktif yang tertunda.
                if (isset($payload['lembaga_selesai']) && is_array($payload['lembaga_selesai'])) {
                    return empty($this->getEligibleLembagaIds($tahun, true));
                }

                return true;
            }

            if (isset($payload['lembaga_selesai']) && is_array($payload['lembaga_selesai'])) {
                if (isset($payload['lembaga_selesai'][$lembagaId]) || isset($payload['lembaga_selesai'][(string) $lembagaId])) {
                    return true;
                }
            } else {
                // Penanda format lama (global) berlaku untuk seluruh lembaga di tahun tersebut
                return true;
            }
        }

        return Transaksi::where('transable_type', Tabungan::class)
            ->when($lembagaId !== null, function ($query) use ($lembagaId) {
                $query->whereHasMorph('transable', [Tabungan::class], function ($tabQuery) use ($lembagaId) {
                    $tabQuery->whereHas('siswa', function ($siswaQuery) use ($lembagaId) {
                        $siswaQuery->where('lembaga_id', $lembagaId);
                    });
                });
            })
            ->where(function ($query) use ($tahun) {
                $query->where('kode', 'like', "ADM{$tahun}%")
                    ->orWhere(function ($legacy) use ($tahun) {
                        $legacy->whereYear('created_at', $tahun)
                            ->where('kode', 'like', 'KTB%')
                            ->where('keterangan', 'like', '%Administrasi%');
                    });
            })
            ->exists();
    }

    /**
     * Memproses pemotongan tabungan dan mencatat transaksi ganda:
     * 1. Tabel Riwayat Tabungan (mutasi keluar pada rekening tabungan siswa)
     * 2. Tabel Transaksi Kas (mutasi masuk pada buku kas potongan admin)
     */
    public function prosesTransaksi(string $kasPotonganId, Tabungan $tabungan, int $jumlah, int $tahun, string $userId): void
    {
        DB::transaction(function () use ($kasPotonganId, $tabungan, $jumlah, $tahun, $userId) {
            $kasNama = $tabungan->kas?->nama ?? 'Tabungan';
            $siswaNama = $tabungan->siswa?->nama ?? 'Siswa';

            // Generate kode unik untuk mutasi tabungan (ADM + TAHUN + MMDD + RANDOM)
            $kodeTabungan = 'ADM'.$tahun.date('md').strtoupper(Str::random(4));
            while (Transaksi::where('kode', $kodeTabungan)->exists()) {
                $kodeTabungan = 'ADM'.$tahun.date('md').strtoupper(Str::random(4));
            }

            // Generate kode unik untuk kas masuk admin (MTX + TAHUN + MMDD + RANDOM)
            $kodeKas = 'MTX'.$tahun.date('md').strtoupper(Str::random(4));
            while (Transaksi::where('kode', $kodeKas)->exists()) {
                $kodeKas = 'MTX'.$tahun.date('md').strtoupper(Str::random(4));
            }

            // 1. CATAT KE TABEL RIWAYAT TABUNGAN (transable = Tabungan)
            Transaksi::create([
                'kode' => $kodeTabungan,
                'transable_type' => Tabungan::class,
                'transable_id' => $tabungan->id,
                'jumlah' => -abs($jumlah), // minus agar terdeteksi sebagai potongan/keluar
                'keterangan' => "Biaya Administrasi {$kasNama} Tahun {$tahun} ({$siswaNama})",
                'user_id' => $userId,
            ]);

            // 2. CATAT KE TABEL TRANSAKSI KAS / BUKU BESAR (transable = Kas Admin)
            Transaksi::create([
                'kode' => $kodeKas,
                'transable_type' => Kas::class,
                'transable_id' => $kasPotonganId,
                'jumlah' => abs($jumlah), // positif sebagai kas masuk
                'keterangan' => "Penerimaan Administrasi {$kasNama} Tahun {$tahun} - {$siswaNama}",
                'user_id' => $userId,
            ]);

            // 3. Potong Saldo Tabungan Siswa
            $tabungan->decrement('saldo', $jumlah);

            // 4. Sinkronisasi Saldo Kas jika kas tabungan terpisah dari kas admin potongan
            if ($tabungan->kas_id !== $kasPotonganId) {
                if ($tabungan->kas) {
                    $tabungan->kas->decrement('saldo', $jumlah);
                }

                $kasPotongan = Kas::find($kasPotonganId);
                if ($kasPotongan) {
                    $kasPotongan->increment('saldo', $jumlah);
                }
            }
        });
    }

    private function resolveUserId(): string
    {
        if ($this->user_id && User::where('id', $this->user_id)->exists()) {
            return $this->user_id;
        }

        return (string) (User::where('role_id', 1)->value('id') ?? User::first()?->id);
    }

    /**
     * Catat ringkasan eksekusi tahunan per lembaga pada tabel settings.
     *
     * @param  array<int, array<string, mixed>>  $lembagaDiproses
     */
    private function tandaiTahunSelesai(int $tahun, int $totalDiproses, int $totalNominal, string $userId, array $lembagaDiproses): void
    {
        $existing = Setting::where('key', 'tabungan_admin_'.$tahun)->first();
        $existingPayload = is_array($existing?->payload) ? $existing->payload : [];
        $existingLembagaSelesai = is_array($existingPayload['lembaga_selesai'] ?? null)
            ? $existingPayload['lembaga_selesai']
            : [];

        foreach ($lembagaDiproses as $lembagaId => $detail) {
            $existingLembagaSelesai[(string) $lembagaId] = $detail;
        }

        $totalRekeningAkumulasi = (int) collect($existingLembagaSelesai)->sum('total_rekening');
        $totalNominalAkumulasi = (int) collect($existingLembagaSelesai)->sum('total_nominal');

        Setting::updateOrCreate(
            ['key' => 'tabungan_admin_'.$tahun],
            [
                'payload' => array_merge($existingPayload, [
                    'tahun' => $tahun,
                    'tanggal_eksekusi' => now()->toDateTimeString(),
                    'total_rekening' => $totalRekeningAkumulasi ?: $totalDiproses,
                    'total_nominal' => $totalNominalAkumulasi ?: $totalNominal,
                    'user_id' => $userId,
                    'lembaga_selesai' => $existingLembagaSelesai,
                ]),
            ]
        );

        // Pasang cache sesuai jadwal sisa lembaga di tahun berjalan
        $remainingFuture = array_diff($this->getEligibleLembagaIds($tahun, true), $this->getEligibleLembagaIds($tahun, false));
        $ttl = empty($remainingFuture)
            ? max(3600, (int) (strtotime(($tahun + 1).'-01-01 00:00:00') - time()))
            : max(3600, (int) (strtotime(date('Y-m-01 00:00:00', strtotime('+1 month'))) - time()));

        Cache::put('tabungan_admin_checked_'.$tahun, true, $ttl);
    }

    private function generatePesan($s, $rincian_tabungan, $total_tabungan, $jumlah_potongan): string
    {
        return WhatsappService::prosesPesan(
            siswa: $s,
            data: [
                'lembaga' => config('custom.lembaga.'.$s->lembaga_id.'.nama'),
                'kontak.nama' => config('custom.lembaga.'.$s->lembaga_id.'.kontak'),
                'tabungan.potongan' => 'Rp '.number_format($jumlah_potongan, 0, ',', '.'),
                'tabungan.rincian' => $rincian_tabungan,
                'tabungan.total' => 'Rp '.number_format($total_tabungan, 0, ',', '.'),
            ],
            jenis: 'tabungan.potongan'
        );
    }
}
