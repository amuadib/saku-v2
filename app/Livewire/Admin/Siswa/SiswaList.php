<?php

namespace App\Livewire\Admin\Siswa;

use App\Jobs\GenerateUserSiswaJob;
use App\Models\Kelas;
use App\Models\Penjualan;
use App\Models\Siswa;
use App\Models\User;
use App\Services\WhatsappService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class SiswaList extends Component
{
    use WithPagination;

    public $search = '';

    public $filter_lembaga = '';

    public $filter_kelas = '';

    public $filter_status = '';

    public $filter_label = '';

    public $export_fields = [
        'nis_nisn' => true,
        'nama' => true,
        'jenis_kelamin' => true,
        'tempat_tanggal_lahir' => false,
        'agama' => false,
        'alamat' => false,
        'telepon' => true,
        'orangtua' => false,
        'lembaga' => true,
        'kelas' => true,
        'status' => true,
        'label' => false,
    ];

    public $selected = [];

    public $selectAllPage = false;

    public $selectAll = false;

    public $showDeleteModal = false;

    public $deleteConfirmationCode = '';

    public $inputConfirmationCode = '';

    public $showSyncOutputModal = false;

    public $syncOutput = '';

    public $showMagicLinkModal = false;

    public $magicLinkUrl = '';

    public $magicLinkSiswaName = '';

    public $magicLinkSiswaId = null;

    public bool $isGeneratingUser = false;

    // Penjualan Modal Properties removed (extracted to SiswaPenjualanModal)

    public function mount()
    {
        Gate::authorize('viewAny', Siswa::class);

        $userId = auth()->id();
        if ($userId && Cache::has('generate_user_siswa_running_'.$userId)) {
            $this->isGeneratingUser = true;
        }

        $this->checkGenerateUserStatus();
    }

    public function updating($property, $value)
    {
        if (in_array($property, ['search', 'filter_lembaga', 'filter_kelas', 'filter_status', 'filter_label'])) {
            $this->resetPage();
            $this->selected = [];
            $this->selectAllPage = false;
            $this->selectAll = false;
        }

        if ($property === 'filter_lembaga') {
            $this->filter_kelas = '';
        }
    }

    public function updatedSelectAllPage($value)
    {
        if ($value) {
            $this->selected = $this->getSiswaQuery()->paginate(10)->pluck('id')->map(fn ($id) => (string) $id)->toArray();
        } else {
            $this->selected = [];
            $this->selectAll = false;
        }
    }

    public function updatedSelected()
    {
        $this->selectAllPage = false;
        $this->selectAll = false;
    }

    public function selectAllMatching()
    {
        $this->selectAll = true;
        $this->selected = $this->getSiswaQuery()->pluck('id')->map(fn ($id) => (string) $id)->toArray();
    }

    public function deselectAll()
    {
        $this->selectAll = false;
        $this->selectAllPage = false;
        $this->selected = [];
    }

    public function generateMagicLink($siswa_id)
    {
        $siswa = Siswa::find($siswa_id);
        if (! $siswa) {
            return;
        }

        $user = User::where('authable_type', Siswa::class)
            ->where('authable_id', $siswa->id)
            ->first();

        if (! $user) {
            \Flux::toast('User belum digenerate untuk siswa ini. Silakan generate user terlebih dahulu.', variant: 'danger');

            return;
        }

        $this->magicLinkSiswaId = $siswa->id;
        $this->magicLinkSiswaName = $siswa->nama;
        $this->magicLinkUrl = $user->getMagicLoginUrl();

        $this->showMagicLinkModal = true;
    }

    public function regenerateMagicLink()
    {
        if (! $this->magicLinkSiswaId) {
            return;
        }

        $siswa = Siswa::find($this->magicLinkSiswaId);
        if (! $siswa) {
            return;
        }

        $user = User::where('authable_type', Siswa::class)
            ->where('authable_id', $siswa->id)
            ->first();

        if (! $user) {
            \Flux::toast('User tidak ditemukan.', variant: 'danger');

            return;
        }

        $user->regenerateMagicToken();
        $this->magicLinkUrl = $user->getMagicLoginUrl();

        \Flux::toast('Magic link berhasil di-regenerate. Link lama otomatis tidak berlaku lagi.', variant: 'success');
    }

    public function kirimMagicLink()
    {
        if (empty($this->selected) && ! $this->selectAll) {
            return;
        }

        $query = $this->getSiswaQuery();

        if (! $this->selectAll) {
            $query->whereIn('id', $this->selected);
        }

        $records = $query->get();

        $pesan = [];
        foreach ($records as $s) {
            if (empty($s->telepon)) {
                continue;
            }
            $nomor = env('APP_ENV') == 'local' ? config('whatsapp.WHATSAPP_TEST_NUMBER') : ''.$s->telepon;
            $teksPesan = WhatsappService::prosesPesan(
                siswa: $s,
                data: [],
                jenis: 'link.resend'
            );
            if ($teksPesan === '') {
                continue;
            }
            $pesan[] = [
                'name' => $s->nama,
                'number' => $nomor,
                'message' => $teksPesan,
                'sessionId' => WhatsappService::getSessionId($s),
            ];
        }
        if (count($pesan) > 0) {
            $response = WhatsappService::kirimWa(
                kumpulan_pesan: $pesan
            );

            if ($response['status'] == 'success') {
                session()->flash('message', 'Magic link untuk siswa terpilih telah dikirimkan');
            } else {
                Log::error('Gagal mengirim pesan. Response: '.json_encode($response));
                session()->flash('error', 'Gagal mengirim pesan. '.$response['message']);
            }
        } else {
            session()->flash('error', 'Data siswa terpilih tidak memiliki nomor telepon');
        }

        $this->deselectAll();
    }

    public function kirimTagihan()
    {
        if (empty($this->selected) && ! $this->selectAll) {
            return;
        }

        $query = $this->getSiswaQuery();

        if (! $this->selectAll) {
            $query->whereIn('id', $this->selected);
        }

        $records = $query->with('tagihan')->get();

        $pesan = [];
        foreach ($records as $s) {
            if (empty($s->telepon)) {
                continue;
            }
            $nomor = env('APP_ENV') == 'local' ? config('whatsapp.WHATSAPP_TEST_NUMBER') : ''.$s->telepon;
            $rincian = '';
            $no = 1;
            $total = 0;

            foreach ($s->tagihan as $t) {
                if (! $t->isLunas()) {
                    $tgl = $t->updated_at == null ? $t->created_at->format('d-m-Y') : $t->updated_at->format('d-m-Y');
                    $rincian .= $no.'. '.ucfirst($t->keterangan).' ('.$tgl.'): Rp '.number_format($t->jumlah, thousands_separator: '.').PHP_EOL;
                    $total += $t->jumlah;
                    $no++;
                }
            }

            if ($total == 0) {
                continue;
            }

            $pesan[] = [
                'name' => $s->nama,
                'number' => $nomor,
                'message' => WhatsappService::prosesPesan(
                    siswa: $s,
                    data: [
                        'lembaga' => config('custom.lembaga.'.$s->lembaga_id.'.nama'),
                        'kontak.nama' => config('custom.lembaga.'.$s->lembaga_id.'.kontak'),
                        'tagihan.rincian' => $rincian,
                        'tagihan.total' => 'Rp '.number_format($total, thousands_separator: '.'),
                    ],
                    jenis: $s->status == 3 ? 'tagihan.daftar_alumni' : 'tagihan.daftar'
                ),
                'sessionId' => WhatsappService::getSessionId($s),
            ];
        }

        if (count($pesan) > 0) {
            $response = WhatsappService::kirimWa(
                kumpulan_pesan: $pesan
            );

            if ($response['status'] == 'success') {
                session()->flash('message', 'Data Tagihan siswa terpilih telah dikirimkan');
            } else {
                Log::error('Gagal mengirim pesan. Response: '.json_encode($response));
                session()->flash('error', 'Gagal mengirim pesan. '.$response['message']);
            }
        } else {
            session()->flash('message', 'Tagihan untuk siswa tidak ditemukan');
        }

        $this->deselectAll();
    }

    public function confirmBulkDelete()
    {
        if (empty($this->selected)) {
            return;
        }
        $this->deleteConfirmationCode = strtoupper(Str::random(6));
        $this->inputConfirmationCode = '';
        $this->showDeleteModal = true;
    }

    public function executeBulkDelete()
    {
        if (strtoupper($this->inputConfirmationCode) !== $this->deleteConfirmationCode) {
            $this->addError('inputConfirmationCode', 'Kode konfirmasi tidak cocok.');

            return;
        }

        $siswas = Siswa::whereIn('id', $this->selected)->get();
        foreach ($siswas as $siswa) {
            Gate::authorize('delete', $siswa);
            $siswa->delete();
        }

        $this->selected = [];
        $this->selectAll = false;
        $this->selectAllPage = false;
        $this->showDeleteModal = false;
        $this->deleteConfirmationCode = '';
        $this->inputConfirmationCode = '';

        session()->flash('message', 'Data siswa terpilih berhasil dihapus.');
    }

    public function generateUserSiswa(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $lembagaId = $user->isAdmin() ? null : ($user->authable->lembaga_id ?? null);
        $siswaIds = ! empty($this->selected) ? $this->selected : null;
        $targetText = $siswaIds ? count($siswaIds).' siswa terpilih' : 'seluruh siswa aktif';

        $this->isGeneratingUser = true;
        Cache::put('generate_user_siswa_running_'.$user->id, true, 600);
        Cache::forget('generate_user_siswa_status_'.$user->id);

        GenerateUserSiswaJob::dispatch(
            userId: (string) $user->id,
            lembagaId: $lembagaId,
            siswaIds: $siswaIds
        );

        $this->deselectAll();

        \Flux::toast("Proses generate user untuk {$targetText} sedang berjalan di latar belakang...", variant: 'info');
    }

    public function checkGenerateUserStatus(): void
    {
        $userId = auth()->id();
        if (! $userId) {
            return;
        }

        $status = Cache::pull('generate_user_siswa_status_'.$userId);

        if ($status) {
            $this->isGeneratingUser = false;
            Cache::forget('generate_user_siswa_running_'.$userId);

            $count = $status['count'] ?? 0;
            $total = $status['total'] ?? 0;

            if ($count > 0) {
                \Flux::toast("Selesai! Berhasil membuat {$count} akun user siswa baru.", variant: 'success');
            } else {
                \Flux::toast("Selesai! Semua siswa ({$total}) sudah memiliki akun user.", variant: 'warning');
            }

            $this->resetPage();
        } elseif (! Cache::has('generate_user_siswa_running_'.$userId)) {
            $this->isGeneratingUser = false;
        }
    }

    public function exportData()
    {
        if (empty($this->selected) && ! $this->selectAll) {
            \Flux::toast('Tidak ada data yang dipilih.', variant: 'danger');

            return;
        }

        $query = $this->getSiswaQuery();
        if (! $this->selectAll) {
            $query->whereIn('id', $this->selected);
        }

        $siswas = $query->with('kelas')->get();

        $filename = 'export_siswa_'.date('Ymd_His').'.csv';

        $callback = function () use ($siswas) {
            $file = fopen('php://output', 'w');

            // Add BOM for Excel UTF-8 compatibility
            fwrite($file, $bom = (chr(0xEF).chr(0xBB).chr(0xBF)));

            $headers = [];
            if ($this->export_fields['nis_nisn']) {
                $headers[] = 'NIS';
                $headers[] = 'NISN';
            }
            if ($this->export_fields['nama']) {
                $headers[] = 'Nama Siswa';
            }
            if ($this->export_fields['jenis_kelamin']) {
                $headers[] = 'Jenis Kelamin';
            }
            if ($this->export_fields['tempat_tanggal_lahir']) {
                $headers[] = 'Tempat Lahir';
                $headers[] = 'Tanggal Lahir';
            }
            if ($this->export_fields['agama']) {
                $headers[] = 'Agama';
            }
            if ($this->export_fields['alamat']) {
                $headers[] = 'Alamat';
            }
            if ($this->export_fields['telepon']) {
                $headers[] = 'Telepon/WhatsApp';
            }
            if ($this->export_fields['orangtua']) {
                $headers[] = 'Nama Ayah';
                $headers[] = 'Nama Ibu';
            }
            if ($this->export_fields['lembaga']) {
                $headers[] = 'Lembaga';
            }
            if ($this->export_fields['kelas']) {
                $headers[] = 'Kelas';
            }
            if ($this->export_fields['status']) {
                $headers[] = 'Status';
            }
            if ($this->export_fields['label']) {
                $headers[] = 'Label';
            }

            fputcsv($file, $headers);

            foreach ($siswas as $siswa) {
                $row = [];
                if ($this->export_fields['nis_nisn']) {
                    $row[] = $siswa->nis;
                    $row[] = $siswa->nisn;
                }
                if ($this->export_fields['nama']) {
                    $row[] = $siswa->nama;
                }
                if ($this->export_fields['jenis_kelamin']) {
                    $row[] = $siswa->jenis_kelamin === 'l' ? 'Laki-laki' : ($siswa->jenis_kelamin === 'p' ? 'Perempuan' : '');
                }
                if ($this->export_fields['tempat_tanggal_lahir']) {
                    $row[] = $siswa->tempat_lahir;
                    $row[] = $siswa->tanggal_lahir ? Carbon::parse($siswa->tanggal_lahir)->format('d/m/Y') : '';
                }
                if ($this->export_fields['agama']) {
                    $row[] = $siswa->agama;
                }
                if ($this->export_fields['alamat']) {
                    $row[] = $siswa->alamat;
                }
                if ($this->export_fields['telepon']) {
                    $row[] = $siswa->telepon;
                }
                if ($this->export_fields['orangtua']) {
                    $row[] = $siswa->nama_ayah;
                    $row[] = $siswa->nama_ibu;
                }
                if ($this->export_fields['lembaga']) {
                    $row[] = config('custom.lembaga.'.$siswa->lembaga_id.'.nama');
                }
                if ($this->export_fields['kelas']) {
                    $row[] = $siswa->kelas ? $siswa->kelas->nama : '';
                }
                if ($this->export_fields['status']) {
                    $row[] = config('custom.siswa.status.'.$siswa->status);
                }
                if ($this->export_fields['label']) {
                    $row[] = $siswa->tags->pluck('name')->implode(', ');
                }

                fputcsv($file, $row);
            }
            fclose($file);
        };

        \Flux::modal('export-modal')->close();

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function syncSiswa()
    {
        try {
            Artisan::call('sync:siswa');
            $this->syncOutput = Artisan::output();
            $this->showSyncOutputModal = true;

            if (str_contains($this->syncOutput, 'Gagal') || str_contains($this->syncOutput, 'Terjadi kesalahan')) {
                \Flux::toast('Gagal melakukan sinkronisasi data siswa.', variant: 'danger');
            } else {
                \Flux::toast('Sinkronisasi data siswa berhasil dijalankan.', variant: 'success');
            }
        } catch (\Exception $e) {
            $this->syncOutput = "Terjadi kesalahan saat sinkronisasi:\n".$e->getMessage();
            $this->showSyncOutputModal = true;
            \Flux::toast('Terjadi kesalahan saat sinkronisasi: '.$e->getMessage(), variant: 'danger');
        }
    }

    public function render()
    {
        $kelas_items = collect();

        if (auth()->user()->isAdmin()) {
            if ($this->filter_lembaga) {
                $kelas_items = Kelas::whereHas('periode', fn ($q) => $q->where('aktif', 1))
                    ->where('lembaga_id', $this->filter_lembaga)
                    ->orderBy('nama')
                    ->get();
            }
        } else {
            $userLembagaId = auth()->user()->authable->lembaga_id ?? null;
            if ($userLembagaId) {
                $kelas_items = Kelas::whereHas('periode', fn ($q) => $q->where('aktif', 1))
                    ->where('lembaga_id', $userLembagaId)
                    ->orderBy('nama')
                    ->get();
            }
        }

        $siswa_items = $this->getSiswaQuery()->paginate(10);

        $statsQuery = clone $this->getSiswaQuery();
        $stats = [
            'totalSiswa' => (clone $statsQuery)->count(),
            'siswaAktif' => (clone $statsQuery)->where('status', 1)->count(),
            'siswaNonaktif' => (clone $statsQuery)->where('status', '!=', 1)->count(),
            'loginMingguIni' => (clone $statsQuery)->where('last_login_at', '>=', now()->subDays(7))->count(),
        ];

        return view('livewire.admin.siswa.siswa-list', [
            'siswa_items' => $siswa_items,
            'kelas_items' => $kelas_items,
            'stats' => $stats,
        ])->layout('components.admin-layout');
    }

    public function getSiswaQuery()
    {
        return Siswa::with('kelas', 'tags')
            ->when(! auth()->user()->isAdmin(), function ($q) {
                $q->where('lembaga_id', auth()->user()->authable->lembaga_id ?? null);
            })
            ->when($this->search, function ($q) {
                $q->where(function ($sub) {
                    $sub->where('nama', 'like', '%'.$this->search.'%')
                        ->orWhere('nis', 'like', '%'.$this->search.'%')
                        ->orWhere('nisn', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->filter_lembaga, function ($q) {
                $q->where('lembaga_id', $this->filter_lembaga);
            })
            ->when($this->filter_kelas, function ($q) {
                $q->where('kelas_id', $this->filter_kelas);
            })
            ->when($this->filter_status, function ($q) {
                $q->where('status', $this->filter_status);
            })
            ->when($this->filter_label, function ($q) {
                $q->whereHas('tags', function ($sub) {
                    $sub->where('tags.id', $this->filter_label);
                });
            })
            ->orderBy('nama')
            ->orderBy('id');
    }
}
