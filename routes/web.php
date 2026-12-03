<?php

use App\Http\Controllers\PrintController;
use App\Livewire\Admin\Barang\BarangForm;
use App\Livewire\Admin\Barang\BarangList;
use App\Livewire\Admin\Chat\ChatIndex;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Informasi\InformasiForm as AdminInformasiForm;
use App\Livewire\Admin\Informasi\InformasiList as AdminInformasiList;
use App\Livewire\Admin\Kas\KasForm;
use App\Livewire\Admin\Kas\KasList;
use App\Livewire\Admin\Kelas\KelasForm;
use App\Livewire\Admin\Kelas\KelasList;
use App\Livewire\Admin\LogAktivitas\LogAktivitasList;
use App\Livewire\Admin\Pembelian\PembelianForm;
use App\Livewire\Admin\Pembelian\PembelianList;
use App\Livewire\Admin\Pengaduan\PengaduanForm;
use App\Livewire\Admin\Pengaduan\PengaduanList;
use App\Livewire\Admin\Penjualan\PenjualanForm;
use App\Livewire\Admin\Penjualan\PenjualanList;
use App\Livewire\Admin\Periode\PeriodeForm;
use App\Livewire\Admin\Periode\PeriodeList;
use App\Livewire\Admin\Setting\SettingForm;
use App\Livewire\Admin\Siswa\SiswaAktivitas;
use App\Livewire\Admin\Siswa\SiswaForm;
use App\Livewire\Admin\Siswa\SiswaList;
use App\Livewire\Admin\Siswa\SiswaShow;
use App\Livewire\Admin\Supplier\SupplierForm;
use App\Livewire\Admin\Supplier\SupplierList;
use App\Livewire\Admin\Tabungan\TabunganForm;
use App\Livewire\Admin\Tabungan\TabunganList;
use App\Livewire\Admin\Tabungan\TabunganRiwayat;
use App\Livewire\Admin\Tagihan\TagihanForm;
use App\Livewire\Admin\Tagihan\TagihanList;
use App\Livewire\Admin\Tagihan\TagihanRekap;
use App\Livewire\Admin\Transaksi\TransaksiForm;
use App\Livewire\Admin\Transaksi\TransaksiList;
use App\Livewire\Admin\User\UserForm;
use App\Livewire\Admin\User\UserList;
use App\Livewire\Admin\WaTemplate\WaTemplateForm;
use App\Livewire\Admin\WaTemplate\WaTemplateList;
use App\Livewire\Siswa\Chat;
use App\Livewire\Siswa\Informasi;
use App\Livewire\Siswa\KartuSiswa;
use App\Livewire\Siswa\Profil;
use App\Livewire\Siswa\ProfilDetail;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

// Short & compact magic login URL: /m/{identifier}/{token}
Route::get('/m/{identifier}/{token}', function (string $identifier, string $token) {
    $user = User::where('username', $identifier)
        ->orWhere('id', $identifier)
        ->first();

    if (! $user || ! $user->isValidMagicToken($token)) {
        abort(401, 'Link tidak valid.');
    }

    auth()->login($user);

    return redirect('/dashboard');
})->middleware('throttle:30,1')->name('login.magic');

// Backward compatibility for existing /login/magic/{user} links
Route::get('/login/magic/{user}', function (User $user) {
    $token = request()->query('token') ?? request()->query('s');
    if ($token && $user->isValidMagicToken($token)) {
        auth()->login($user);

        return redirect('/dashboard');
    }

    if (request()->hasValidSignature(false) || request()->hasValidSignature(true)) {
        auth()->login($user);

        return redirect('/dashboard');
    }

    abort(401, 'Link tidak valid.');
})->name('login.magic.legacy');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', function () {
        if (auth()->user()->authable_type === Siswa::class) {
            return redirect()->route('siswa.dashboard');
        }

        return redirect()->route('admin.dashboard');
    })->name('dashboard');

    // Route khusus Siswa
    Route::get('/dashboard-siswa', App\Livewire\Siswa\Dashboard::class)->name('siswa.dashboard');
    Route::get('/informasi', Informasi::class)->name('siswa.informasi');
    Route::get('/profil', Profil::class)->name('siswa.profil');
    Route::get('/profil-siswa', ProfilDetail::class)->name('siswa.profil.detail');
    Route::get('/riwayat-tabungan', App\Livewire\Siswa\TabunganRiwayat::class)->name('siswa.tabungan.riwayat');
    Route::get('/saldo-tabungan', App\Livewire\Siswa\TabunganList::class)->name('siswa.tabungan.list');
    Route::get('/tagihan', App\Livewire\Siswa\TagihanList::class)->name('siswa.tagihan');
    Route::get('/transaksi', App\Livewire\Siswa\TransaksiList::class)->name('siswa.transaksi');
    Route::get('/kartu-siswa', KartuSiswa::class)->name('siswa.kartu');
    Route::get('/chat', Chat::class)->name('siswa.chat');

    Route::get('/leave-impersonate', function () {
        if (session()->has('impersonate_by')) {
            $original = User::find(session()->pull('impersonate_by'));
            if ($original) {
                auth()->login($original);
            }

            return redirect()->route('admin.user.index')->with('message', 'Kembali ke akun semula.');
        }

        return redirect()->route('dashboard');
    })->name('leave-impersonate');
});

Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Dashboard::class)->name('dashboard');

    // Barang CRUD
    Route::get('/barang', BarangList::class)->name('barang.index');
    Route::get('/barang/create', BarangForm::class)->name('barang.create');
    Route::get('/barang/{barang}/edit', BarangForm::class)->name('barang.edit');

    // Kas CRUD
    Route::get('/kas', KasList::class)->name('kas.index');
    Route::get('/kas/create', KasForm::class)->name('kas.create');
    Route::get('/kas/{kas}/edit', KasForm::class)->name('kas.edit');

    // Kelas CRUD
    Route::get('/kelas', KelasList::class)->name('kelas.index');
    Route::get('/kelas/create', KelasForm::class)->name('kelas.create');
    Route::get('/kelas/{kelas}/edit', KelasForm::class)->name('kelas.edit');

    // Periode CRUD
    Route::get('/periode', PeriodeList::class)->name('periode.index');
    Route::get('/periode/create', PeriodeForm::class)->name('periode.create');
    Route::get('/periode/{periode}/edit', PeriodeForm::class)->name('periode.edit');

    // Siswa CRUD
    Route::get('/siswa', SiswaList::class)->name('siswa.index');
    Route::get('/siswa/create', SiswaForm::class)->name('siswa.create');
    Route::get('/siswa/{siswa}/edit', SiswaForm::class)->name('siswa.edit');
    Route::get('/siswa/{siswa}', SiswaShow::class)->name('siswa.show');
    Route::get('/siswa/{siswa}/aktivitas', SiswaAktivitas::class)->name('siswa.aktivitas');
    Route::get('/siswa/{siswa}/cetak-tagihan', [PrintController::class, 'cetakTagihan'])->name('siswa.cetak-tagihan');
    Route::get('/siswa/{siswa}/cetak-kwitansi', [PrintController::class, 'cetakKwitansi'])->name('siswa.cetak-kwitansi');
    Route::get('/siswa/{siswa}/cetak-transaksi', [PrintController::class, 'cetakTransaksi'])->name('siswa.cetak-transaksi');

    // User CRUD
    Route::get('/user', UserList::class)->name('user.index');
    Route::get('/user/create', UserForm::class)->name('user.create');
    Route::get('/user/{user}/edit', UserForm::class)->name('user.edit');
    Route::get('/user/{user}/impersonate', function (User $user) {
        if (! auth()->user()->can('impersonate', $user)) {
            abort(403);
        }
        session()->put('impersonate_by', auth()->id());
        auth()->login($user);

        if ($user->authable_type === Siswa::class || $user->role_id === 5) {
            return redirect()->route('siswa.dashboard')->with('message', 'Mode impersonasi aktif untuk siswa: '.($user->authable->nama ?? $user->username));
        }

        return redirect()->route('admin.dashboard')->with('message', 'Berhasil login sebagai '.$user->username);
    })->name('user.impersonate');

    Route::get('/leave-impersonate', function () {
        return redirect()->route('leave-impersonate');
    })->name('leave-impersonate');

    // Supplier CRUD
    Route::get('/supplier', SupplierList::class)->name('supplier.index');
    Route::get('/supplier/create', SupplierForm::class)->name('supplier.create');
    Route::get('/supplier/{supplier}/edit', SupplierForm::class)->name('supplier.edit');

    // Tabungan CRUD
    Route::get('/tabungan', TabunganList::class)->name('tabungan.index');
    Route::get('/tabungan/create', TabunganForm::class)->name('tabungan.create');
    Route::get('/tabungan/{tabungan}/edit', TabunganForm::class)->name('tabungan.edit');
    Route::get('/tabungan/{tabungan}/riwayat', TabunganRiwayat::class)->name('tabungan.riwayat');

    // Tagihan CRUD
    Route::get('/tagihan', TagihanList::class)->name('tagihan.index');
    Route::get('/tagihan/create', TagihanForm::class)->name('tagihan.create');
    Route::get('/tagihan/rekap', TagihanRekap::class)->name('tagihan.rekap');
    Route::get('/tagihan/{tagihan}/edit', TagihanForm::class)->name('tagihan.edit');

    // Pembelian CRUD
    Route::get('/pembelian', PembelianList::class)->name('pembelian.index');
    Route::get('/pembelian/create', PembelianForm::class)->name('pembelian.create');
    Route::get('/pembelian/{pembelian}/edit', PembelianForm::class)->name('pembelian.edit');

    // Chat Siswa
    Route::get('/chat', ChatIndex::class)->name('chat.index');

    // Pengaduan CRUD
    Route::get('/pengaduan', PengaduanList::class)->name('pengaduan.index');
    Route::get('/pengaduan/create', PengaduanForm::class)->name('pengaduan.create');
    Route::get('/pengaduan/{pengaduan}/edit', PengaduanForm::class)->name('pengaduan.edit');

    // Informasi CRUD
    Route::get('/informasi', AdminInformasiList::class)->name('informasi.index');
    Route::get('/informasi/create', AdminInformasiForm::class)->name('informasi.create');
    Route::get('/informasi/{informasi}/edit', AdminInformasiForm::class)->name('informasi.edit');

    // Template Pesan WhatsApp CRUD
    Route::get('/wa-template', WaTemplateList::class)->name('wa-template.index');
    Route::get('/wa-template/create', WaTemplateForm::class)->name('wa-template.create');
    Route::get('/wa-template/{waTemplate}/edit', WaTemplateForm::class)->name('wa-template.edit');

    // Penjualan CRUD
    Route::get('/penjualan', PenjualanList::class)->name('penjualan.index');
    Route::get('/penjualan/create', PenjualanForm::class)->name('penjualan.create');
    Route::get('/penjualan/{penjualan}/edit', PenjualanForm::class)->name('penjualan.edit');

    // Transaksi (Buku Besar) - Read Only List for now
    Route::get('/transaksi', TransaksiList::class)->name('transaksi.index');
    Route::get('/transaksi/create', TransaksiForm::class)->name('transaksi.create');

    // Pengaturan
    Route::get('/pengaturan', SettingForm::class)->name('pengaturan.index');

    // Log Aktivitas
    Route::get('/log-aktivitas', LogAktivitasList::class)->name('log-aktivitas.index');
});

require __DIR__.'/settings.php';
