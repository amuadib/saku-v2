<?php

use App\Livewire\Admin\WaTemplate\WaTemplateForm;
use App\Livewire\Admin\WaTemplate\WaTemplateList;
use App\Models\Anggota;
use App\Models\Kas;
use App\Models\Kelas;
use App\Models\Periode;
use App\Models\Siswa;
use App\Models\Tabungan;
use App\Models\User;
use App\Models\WaTemplate;
use App\Services\WhatsappService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    WaTemplate::clearTemplateCache();

    $this->adminAnggota = Anggota::create([
        'nama' => 'Admin WA',
        'lembaga_id' => 1,
        'jenis_kelamin' => 'l',
    ]);

    $this->admin = User::factory()->create([
        'role_id' => 1,
        'authable_type' => Anggota::class,
        'authable_id' => $this->adminAnggota->id,
    ]);

    $this->periode = Periode::create([
        'nama' => '2026/2027',
        'mulai' => '2026-07-01',
        'selesai' => '2027-06-30',
        'aktif' => true,
    ]);

    $this->kelas = Kelas::create([
        'nama' => '6A',
        'periode_id' => $this->periode->id,
        'lembaga_id' => 1,
        'tingkat' => 6,
    ]);

    $this->siswa = Siswa::create([
        'nis' => '1001',
        'nama' => 'Budi Santoso',
        'status' => 1,
        'lembaga_id' => 1,
        'kelas_id' => $this->kelas->id,
        'jenis_kelamin' => 'l',
        'telepon' => '081234567890',
    ]);

    $this->siswaUser = User::factory()->create([
        'role_id' => 5,
        'username' => '1001',
        'authable_type' => Siswa::class,
        'authable_id' => $this->siswa->id,
    ]);
});

it('melarang siswa mengakses modul template wa dan mengizinkan admin', function () {
    $this->actingAs($this->siswaUser)
        ->get(route('admin.wa-template.index'))
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->get(route('admin.wa-template.index'))
        ->assertOk()
        ->assertSee('Template Pesan WhatsApp');
});

it('otomatis memuat template bawaan dan mendukung toggle aktif, duplikasi, serta reset default', function () {
    $this->actingAs($this->admin);

    Livewire::test(WaTemplateList::class)
        ->assertOk();

    $bayarTpl = WaTemplate::where('kode', 'tagihan.bayar')->first();
    expect($bayarTpl)->not->toBeNull();
    expect($bayarTpl->is_system)->toBeTrue();
    expect(WaTemplate::where('kode', 'tabungan.potongan')->exists())->toBeTrue();
    expect(WaTemplate::where('kode', 'komponen.header')->exists())->toBeTrue();

    // Toggle status
    Livewire::test(WaTemplateList::class)
        ->call('toggleStatus', $bayarTpl->id);

    expect($bayarTpl->fresh()->is_active)->toBeFalse();

    // Ubah isi konten lalu reset ke default
    $bayarTpl->update(['konten' => 'Konten diubah sementara']);
    Livewire::test(WaTemplateList::class)
        ->call('resetDefault', $bayarTpl->id);

    expect($bayarTpl->fresh()->konten)->toContain('{tagihan.keterangan}');
    expect($bayarTpl->fresh()->is_active)->toBeTrue();

    // Duplikasi template
    Livewire::test(WaTemplateList::class)
        ->call('duplicate', $bayarTpl->id)
        ->assertRedirect();

    $copied = WaTemplate::where('kode', 'tagihan_bayar_copy')->first();
    expect($copied)->not->toBeNull();
    expect($copied->is_system)->toBeFalse();

    // Hapus template kustom diperbolehkan, sedangkan template sistem ditolak (403)
    Livewire::test(WaTemplateList::class)
        ->call('delete', $copied->id);

    expect(WaTemplate::find($copied->id))->toBeNull();

    Livewire::test(WaTemplateList::class)
        ->call('delete', $bayarTpl->id)
        ->assertForbidden();
});

it('dapat membuat template kustom baru dan mengedit template melalui form', function () {
    $this->actingAs($this->admin);
    WaTemplate::ensureDefaultsExist();

    // Validasi wajib & format kode
    Livewire::test(WaTemplateForm::class)
        ->set('nama', '')
        ->set('kode', 'INVALID KODE!')
        ->set('konten', '')
        ->call('save')
        ->assertHasErrors(['nama', 'kode', 'konten']);

    // Buat template baru
    Livewire::test(WaTemplateForm::class)
        ->set('nama', 'Pengingat Infaq Ramadhan')
        ->set('kode', 'umum.infaq_ramadhan')
        ->set('tipe', 'pesan')
        ->set('kategori', 'umum')
        ->set('deskripsi', 'Pengumuman program infaq Ramadhan')
        ->set('konten', "{@header}\n\nMari berinfaq untuk ananda *{siswa.nama}* di kelas {siswa.kelas}.\n\n{@footer}")
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.wa-template.index'));

    $created = WaTemplate::where('kode', 'umum.infaq_ramadhan')->first();
    expect($created)->not->toBeNull();
    expect($created->is_system)->toBeFalse();
    expect($created->variabel_tersedia)->toContain('siswa.nama', 'siswa.kelas');

    // Render pesan menggunakan template yang baru dibuat
    $rendered = WhatsappService::prosesPesan($this->siswa->fresh(['kelas', 'auth']), [], 'umum.infaq_ramadhan');
    expect($rendered)->toContain('Budi Santoso');
    expect($rendered)->toContain('kelas 6A');
    expect($rendered)->toContain('Pesan ini dikirim otomatis oleh sistem');

    // Edit template sistem (kode tetap terkunci ke kode asli sistem)
    $systemTpl = WaTemplate::where('kode', 'tabungan.potongan')->firstOrFail();
    Livewire::test(WaTemplateForm::class, ['waTemplate' => $systemTpl])
        ->set('kode', 'coba.ubah.kode')
        ->set('konten', 'Halo *{siswa.nama}*, potongan tabungan {tabungan.potongan} berhasil diproses.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.wa-template.index'));

    expect($systemTpl->fresh()->kode)->toEqual('tabungan.potongan');

    $renderedSystem = WhatsappService::prosesPesan(
        $this->siswa,
        ['tabungan.potongan' => 'Rp 10.000'],
        'tabungan.potongan'
    );
    expect($renderedSystem)->toContain('Halo *Budi Santoso*, potongan tabungan Rp 10.000 berhasil diproses.');
});

it('mengembangkan komponen global dengan aman, menyembunyikan blok kosong, dan mencegah error key hilang', function () {
    WaTemplate::ensureDefaultsExist();

    // Ubah komponen footer global -> semua template yang memakai {@footer} ikut berubah
    $footer = WaTemplate::where('kode', 'komponen.footer')->firstOrFail();
    $footer->update(['konten' => '--- Footer Resmi Terbaru ---']);

    $hasilBayar = WhatsappService::prosesPesan(
        $this->siswa->fresh(['kelas', 'auth']),
        [
            'tagihan.keterangan' => 'SPP November',
            'tagihan.jumlah' => 'Rp 100.000',
        ],
        'tagihan.bayar'
    );

    expect($hasilBayar)->toContain('--- Footer Resmi Terbaru ---');
    expect($hasilBayar)->toContain('SPP November');
    expect($hasilBayar)->toContain('/m/1001/');

    // Uji placeholder yang tidak ada dalam data + proteksi siklus komponen rekursif
    $header = WaTemplate::where('kode', 'komponen.header')->firstOrFail();
    $header->update(['konten' => 'Header {@header} untuk {siswa.nama} ({variabel.tidak.ada})']);

    $safeRendered = WhatsappService::prosesPesan(
        $this->siswa,
        ['tagihan.keterangan' => 'Ujian', 'tagihan.jumlah' => 'Rp 50.000'],
        'tagihan.bayar'
    );
    expect($safeRendered)->toContain('Header  untuk Budi Santoso ()');

    // Siswa tanpa tabungan: {@tabungan_daftar} di tagihan.daftar tidak muncul
    $daftarTanpaTabungan = WhatsappService::prosesPesan(
        $this->siswa->fresh(['kelas', 'tabungan']),
        ['tagihan.rincian' => "1. SPP: Rp 50.000\n", 'tagihan.total' => 'Rp 50.000'],
        'tagihan.daftar'
    );
    expect($daftarTanpaTabungan)->not->toContain('Berikut rincian Tabungan ananda');

    // Siswa dengan tabungan: {@tabungan_daftar} muncul otomatis
    $kas = Kas::create(['nama' => 'Tabungan Wajib', 'lembaga_id' => 1, 'saldo' => 200000, 'tabungan' => true]);
    Tabungan::create(['siswa_id' => $this->siswa->id, 'kas_id' => $kas->id, 'saldo' => 200000]);

    $daftarDenganTabungan = WhatsappService::prosesPesan(
        $this->siswa->fresh(['kelas', 'tabungan.kas']),
        ['tagihan.rincian' => "1. SPP: Rp 50.000\n", 'tagihan.total' => 'Rp 50.000'],
        'tagihan.daftar'
    );
    expect($daftarDenganTabungan)->toContain('Tabungan Wajib');
    expect($daftarDenganTabungan)->toContain('Rp 200.000');

    // Nonaktifkan template -> hasil string kosong
    WaTemplate::where('kode', 'tagihan.bayar')->firstOrFail()->update(['is_active' => false]);
    expect(WhatsappService::prosesPesan($this->siswa, [], 'tagihan.bayar'))->toEqual('');
});
