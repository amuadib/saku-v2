<?php

use App\Http\Middleware\OtomatisPotongAdminTabungan;
use App\Jobs\ProsesAdminTabungan;
use App\Livewire\Admin\Setting\SettingForm;
use App\Models\Anggota;
use App\Models\Kas;
use App\Models\Kelas;
use App\Models\Periode;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\Tabungan;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    config([
        'whatsapp.WA_API_URL' => '',
        'custom.lembaga' => [
            1 => ['nama' => 'SDI Miftahul Ulum', 'singkatan' => 'SDI'],
            2 => ['nama' => 'SMPI Miftahul Ulum', 'singkatan' => 'SMPI'],
        ],
    ]);

    $this->adminAnggota = Anggota::create([
        'nama' => 'Admin Setting',
        'lembaga_id' => 1,
        'jenis_kelamin' => 'l',
    ]);

    $this->admin = User::factory()->create([
        'role_id' => 1,
        'authable_type' => Anggota::class,
        'authable_id' => $this->adminAnggota->id,
    ]);

    $this->kasAdminSdi = Kas::create([
        'nama' => 'Administrasi Tabungan SDI',
        'lembaga_id' => 1,
        'saldo' => 0,
        'tabungan' => false,
    ]);

    $this->kasAdminSmpi = Kas::create([
        'nama' => 'Administrasi Tabungan SMPI',
        'lembaga_id' => 2,
        'saldo' => 0,
        'tabungan' => false,
    ]);

    $this->kasTabunganSdi = Kas::create([
        'nama' => 'Tabungan Wajib SDI',
        'lembaga_id' => 1,
        'saldo' => 500000,
        'tabungan' => true,
    ]);

    $this->kasTabunganSmpi = Kas::create([
        'nama' => 'Tabungan Wajib SMPI',
        'lembaga_id' => 2,
        'saldo' => 500000,
        'tabungan' => true,
    ]);
});

it('dapat menyimpan pengaturan potongan tabungan berbeda per lembaga dan mengizinkan lembaga nonaktif tanpa kas', function () {
    $this->actingAs($this->admin);

    $tahun = (int) date('Y');
    Cache::put('tabungan_admin_checked_'.$tahun, true, 3600);

    Livewire::test(SettingForm::class)
        ->set('potongan_per_lembaga', [
            1 => [
                'aktif' => true,
                'kas_admin_id' => $this->kasAdminSdi->id,
                'jumlah_per_tahun' => 12500,
                'min_saldo_tidak_kena_admin' => 60000,
                'bulan_eksekusi' => 3,
            ],
            2 => [
                'aktif' => false,
                'kas_admin_id' => '', // Lembaga tanpa kas penampung aman jika nonaktif
                'jumlah_per_tahun' => 0,
                'min_saldo_tidak_kena_admin' => 50000,
                'bulan_eksekusi' => 7,
            ],
        ])
        ->call('save')
        ->assertHasNoErrors();

    $setting = Setting::where('key', 'tabungan')->first();
    expect($setting)->not->toBeNull();
    expect($setting->payload['potongan']['aktif'])->toBeTrue();
    expect($setting->payload['potongan']['per_lembaga'][1])->toEqual([
        'aktif' => true,
        'kas_admin_id' => $this->kasAdminSdi->id,
        'min_saldo_tidak_kena_admin' => 60000,
        'jumlah_per_tahun' => 12500,
        'bulan_eksekusi' => 3,
    ]);
    expect($setting->payload['potongan']['per_lembaga'][2])->toEqual([
        'aktif' => false,
        'kas_admin_id' => null,
        'min_saldo_tidak_kena_admin' => 50000,
        'jumlah_per_tahun' => 0,
        'bulan_eksekusi' => 7,
    ]);

    expect(config('custom.tabungan.potongan.per_lembaga.1.jumlah_per_tahun'))->toEqual(12500);
    expect(Cache::has('tabungan_admin_checked_'.$tahun))->toBeFalse();
});

it('mewajibkan kas penampung dan nominal valid jika lembaga diaktifkan', function () {
    $this->actingAs($this->admin);

    Livewire::test(SettingForm::class)
        ->set('potongan_per_lembaga', [
            1 => [
                'aktif' => true,
                'kas_admin_id' => '',
                'jumlah_per_tahun' => 0,
                'min_saldo_tidak_kena_admin' => -10,
                'bulan_eksekusi' => 15,
            ],
            2 => [
                'aktif' => false,
                'kas_admin_id' => '',
                'jumlah_per_tahun' => 0,
                'min_saldo_tidak_kena_admin' => 50000,
                'bulan_eksekusi' => 1,
            ],
        ])
        ->call('save')
        ->assertHasErrors([
            'potongan_per_lembaga.1.kas_admin_id',
            'potongan_per_lembaga.1.jumlah_per_tahun',
            'potongan_per_lembaga.1.min_saldo_tidak_kena_admin',
            'potongan_per_lembaga.1.bulan_eksekusi',
        ]);
});

it('memotong saldo tabungan sesuai konfigurasi masing-masing lembaga dan melewati lembaga nonaktif atau tanpa kas', function () {
    $periode = Periode::create([
        'nama' => '2026/2027',
        'mulai' => '2026-07-01',
        'selesai' => '2027-06-30',
        'aktif' => true,
    ]);

    $kelasSdi = Kelas::create(['nama' => '4A', 'periode_id' => $periode->id, 'lembaga_id' => 1, 'tingkat' => 4]);
    $kelasSmpi = Kelas::create(['nama' => '7A', 'periode_id' => $periode->id, 'lembaga_id' => 2, 'tingkat' => 7]);

    $siswaSdi = Siswa::create([
        'nis' => '4001',
        'nama' => 'Siswa SDI',
        'status' => 1,
        'lembaga_id' => 1,
        'kelas_id' => $kelasSdi->id,
        'jenis_kelamin' => 'l',
    ]);

    $siswaSmpi = Siswa::create([
        'nis' => '4002',
        'nama' => 'Siswa SMPI',
        'status' => 1,
        'lembaga_id' => 2,
        'kelas_id' => $kelasSmpi->id,
        'jenis_kelamin' => 'p',
    ]);

    $tabunganSdi = Tabungan::create(['siswa_id' => $siswaSdi->id, 'kas_id' => $this->kasTabunganSdi->id, 'saldo' => 100000]);
    $tabunganSmpi = Tabungan::create(['siswa_id' => $siswaSmpi->id, 'kas_id' => $this->kasTabunganSmpi->id, 'saldo' => 100000]);

    // Skenario 1: Kedua lembaga aktif dengan nominal & kas penampung berbeda
    config([
        'custom.tabungan.potongan.per_lembaga' => [
            1 => [
                'aktif' => true,
                'kas_admin_id' => $this->kasAdminSdi->id,
                'jumlah_per_tahun' => 10000,
                'min_saldo_tidak_kena_admin' => 50000,
                'bulan_eksekusi' => 1,
            ],
            2 => [
                'aktif' => true,
                'kas_admin_id' => $this->kasAdminSmpi->id,
                'jumlah_per_tahun' => 25000,
                'min_saldo_tidak_kena_admin' => 50000,
                'bulan_eksekusi' => 1,
            ],
        ],
    ]);

    (new ProsesAdminTabungan(user_id: $this->admin->id, tahun: 2026))->handle();

    expect((int) $tabunganSdi->fresh()->saldo)->toEqual(90000);
    expect((int) $tabunganSmpi->fresh()->saldo)->toEqual(75000);
    expect((int) $this->kasAdminSdi->fresh()->saldo)->toEqual(10000);
    expect((int) $this->kasAdminSmpi->fresh()->saldo)->toEqual(25000);
    expect((int) $this->kasTabunganSdi->fresh()->saldo)->toEqual(490000);
    expect((int) $this->kasTabunganSmpi->fresh()->saldo)->toEqual(475000);

    // Skenario 2 (Tahun berbeda): Lembaga 1 aktif, Lembaga 2 tidak punya kas penampung -> hanya Lembaga 1 terpotong
    config([
        'custom.tabungan.potongan.per_lembaga' => [
            1 => [
                'aktif' => true,
                'kas_admin_id' => $this->kasAdminSdi->id,
                'jumlah_per_tahun' => 15000,
                'min_saldo_tidak_kena_admin' => 50000,
                'bulan_eksekusi' => 1,
            ],
            2 => [
                'aktif' => true,
                'kas_admin_id' => null, // Tidak punya kas penampung -> wajib dilewati
                'jumlah_per_tahun' => 25000,
                'min_saldo_tidak_kena_admin' => 50000,
                'bulan_eksekusi' => 1,
            ],
        ],
    ]);

    (new ProsesAdminTabungan(user_id: $this->admin->id, tahun: 2027))->handle();

    expect((int) $tabunganSdi->fresh()->saldo)->toEqual(75000);
    expect((int) $tabunganSmpi->fresh()->saldo)->toEqual(75000); // Tidak terpotong
    expect(Transaksi::where('kode', 'like', 'ADM2027%')->count())->toEqual(1);
});

it('tidak memicu middleware saat seluruh lembaga nonaktif atau belum masuk bulan eksekusi', function () {
    Queue::fake();

    config([
        'custom.tabungan.potongan.per_lembaga' => [
            1 => [
                'aktif' => false,
                'kas_admin_id' => $this->kasAdminSdi->id,
                'jumlah_per_tahun' => 10000,
                'min_saldo_tidak_kena_admin' => 50000,
                'bulan_eksekusi' => 1,
            ],
        ],
    ]);

    $request = Request::create('/admin', 'GET');
    $request->setUserResolver(fn () => $this->admin);
    (new OtomatisPotongAdminTabungan)->handle($request, fn () => new Response('OK', 200));
    app()->terminate();

    Queue::assertNothingPushed();

    $currentMonth = (int) date('n');
    if ($currentMonth < 12) {
        Cache::flush();
        config([
            'custom.tabungan.potongan.per_lembaga' => [
                1 => [
                    'aktif' => true,
                    'kas_admin_id' => $this->kasAdminSdi->id,
                    'jumlah_per_tahun' => 10000,
                    'min_saldo_tidak_kena_admin' => 50000,
                    'bulan_eksekusi' => $currentMonth + 1,
                ],
            ],
        ]);

        (new OtomatisPotongAdminTabungan)->handle($request, fn () => new Response('OK', 200));
        app()->terminate();
        Queue::assertNothingPushed();
    }
});
