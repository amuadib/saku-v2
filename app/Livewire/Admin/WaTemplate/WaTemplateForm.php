<?php

namespace App\Livewire\Admin\WaTemplate;

use App\Models\Siswa;
use App\Models\WaTemplate;
use App\Services\WhatsappService;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

class WaTemplateForm extends Component
{
    public ?WaTemplate $waTemplate = null;

    public string $nama = '';

    public string $kode = '';

    public string $tipe = 'pesan';

    public string $kategori = 'umum';

    public string $deskripsi = '';

    public string $konten = '';

    public bool $is_active = true;

    public bool $is_system = false;

    public bool $kodeEditedManually = false;

    public ?string $previewSiswaId = null;

    public string $testNumber = '';

    public function mount(?WaTemplate $waTemplate = null): void
    {
        $this->testNumber = (string) config('whatsapp.WHATSAPP_TEST_NUMBER', '');

        if ($waTemplate && $waTemplate->exists) {
            Gate::authorize('update', $waTemplate);
            $this->waTemplate = $waTemplate;
            $this->nama = $waTemplate->nama;
            $this->kode = $waTemplate->kode;
            $this->tipe = $waTemplate->tipe;
            $this->kategori = $waTemplate->kategori;
            $this->deskripsi = (string) ($waTemplate->deskripsi ?? '');
            $this->konten = $waTemplate->konten;
            $this->is_active = (bool) $waTemplate->is_active;
            $this->is_system = (bool) $waTemplate->is_system;
            $this->kodeEditedManually = true;
        } else {
            Gate::authorize('create', WaTemplate::class);
            $this->konten = "{@header}\n\nTuliskan isi pesan WhatsApp di sini untuk ananda *{siswa.nama}*.\n\n{@penutup_umum}\n\n{@footer}";
        }
    }

    public function updatedNama(string $value): void
    {
        if (! $this->is_system && ! $this->kodeEditedManually && ! ($this->waTemplate && $this->waTemplate->exists)) {
            $slug = Str::slug($value, '_');
            $prefix = $this->tipe === 'komponen' ? 'komponen.' : ($this->kategori !== '' ? $this->kategori.'.' : '');
            $this->kode = $slug !== '' ? $prefix.$slug : '';
        }
    }

    public function updatedKode(): void
    {
        $this->kodeEditedManually = true;
    }

    public function updatedTipe(string $value): void
    {
        if ($value === 'komponen' && $this->kategori === 'umum') {
            $this->kategori = 'komponen';
        } elseif ($value === 'pesan' && $this->kategori === 'komponen') {
            $this->kategori = 'umum';
        }
    }

    public function updatedPreviewSiswaId(?string $value): void
    {
        if ($value) {
            $siswa = Siswa::find($value);
            if ($siswa && ! empty($siswa->telepon) && ! app()->environment('local')) {
                $this->testNumber = (string) $siswa->telepon;
            }
        }
    }

    public function resetToDefault(): void
    {
        if (! $this->waTemplate || ! $this->waTemplate->exists || ! $this->waTemplate->hasDefaultDefinition()) {
            Flux::toast('Template ini tidak memiliki versi bawaan.', variant: 'warning');

            return;
        }

        Gate::authorize('update', $this->waTemplate);
        $defaults = config('whatsapp.template_defaults', []);
        $default = $defaults[$this->waTemplate->kode] ?? [];
        $this->konten = (string) ($default['konten'] ?? $this->konten);
        $this->deskripsi = (string) ($default['deskripsi'] ?? $this->deskripsi);
        $this->is_active = true;

        Flux::toast('Konten dikembalikan ke versi bawaan (klik Simpan untuk menerapkan ke database).', variant: 'info');
    }

    public function sendTestWa(): void
    {
        $this->validate([
            'konten' => 'required|string',
            'testNumber' => 'required|string|min:8|max:20',
        ], [
            'konten.required' => 'Konten template wajib diisi sebelum mengirim uji coba.',
            'testNumber.required' => 'Nomor tujuan uji coba wajib diisi.',
            'testNumber.min' => 'Nomor tujuan tidak valid.',
        ]);

        $preview = $this->getPreviewMessageProperty();
        $siswa = $this->previewSiswaId ? Siswa::with('kelas')->find($this->previewSiswaId) : null;

        $response = WhatsappService::kirimWa(
            nomor: $this->testNumber,
            pesan: $preview,
            sessionId: $siswa ? WhatsappService::getSessionId($siswa) : 'MU1',
            nama: $siswa?->nama ?? 'Uji Coba Template WA'
        );

        if (($response['status'] ?? '') === 'success') {
            Flux::toast($response['message'] ?? 'Pesan uji coba berhasil dikirim.');
        } else {
            Flux::toast('Gagal mengirim uji coba: '.($response['message'] ?? 'Periksa konfigurasi WA API'), variant: 'danger');
        }
    }

    public function save()
    {
        if ($this->waTemplate && $this->waTemplate->exists) {
            Gate::authorize('update', $this->waTemplate);
            if ($this->is_system) {
                $this->kode = $this->waTemplate->kode;
                $this->tipe = $this->waTemplate->tipe;
            }
        } else {
            Gate::authorize('create', WaTemplate::class);
        }

        $this->kode = trim(strtolower($this->kode));

        $this->validate([
            'nama' => 'required|string|max:120',
            'kode' => [
                'required',
                'string',
                'max:100',
                'regex:/^[a-z0-9._-]+$/',
                Rule::unique('wa_templates', 'kode')->ignore($this->waTemplate?->id),
            ],
            'tipe' => ['required', Rule::in(['pesan', 'komponen'])],
            'kategori' => 'required|string|max:50',
            'deskripsi' => 'nullable|string|max:500',
            'konten' => 'required|string',
            'is_active' => 'boolean',
        ], [
            'nama.required' => 'Nama template wajib diisi.',
            'kode.required' => 'Kode unik template wajib diisi.',
            'kode.regex' => 'Kode template hanya boleh berisi huruf kecil, angka, titik (.), garis bawah (_), atau tanda hubung (-).',
            'kode.unique' => 'Kode template ini sudah digunakan. Gunakan kode lain.',
            'kategori.required' => 'Kategori template wajib diisi.',
            'konten.required' => 'Isi konten template WhatsApp wajib diisi.',
        ]);

        // Ekstrak variabel yang terdeteksi dari konten template
        preg_match_all('/\{([a-zA-Z0-9_.-]+)\}/', $this->konten, $matches);
        $detectedVars = array_values(array_unique($matches[1] ?? []));

        $payload = [
            'nama' => trim($this->nama),
            'kode' => $this->kode,
            'tipe' => $this->tipe,
            'kategori' => trim(strtolower($this->kategori)),
            'deskripsi' => trim($this->deskripsi) !== '' ? trim($this->deskripsi) : null,
            'konten' => $this->konten,
            'variabel_tersedia' => $detectedVars,
            'is_active' => $this->is_active,
        ];

        if ($this->waTemplate && $this->waTemplate->exists) {
            $this->waTemplate->update($payload);
            session()->flash('message', 'Template WA "'.$this->waTemplate->nama.'" berhasil diperbarui.');
        } else {
            $payload['is_system'] = false;
            WaTemplate::create($payload);
            session()->flash('message', 'Template WA baru "'.$payload['nama'].'" berhasil dibuat.');
        }

        return $this->redirect(route('admin.wa-template.index'), navigate: true);
    }

    public function getPreviewMessageProperty(): string
    {
        if (trim($this->konten) === '') {
            return '';
        }

        $siswa = $this->previewSiswaId
            ? Siswa::with(['kelas', 'auth', 'tabungan.kas'])->find($this->previewSiswaId)
            : null;

        return WhatsappService::previewTemplate($this->konten, $siswa);
    }

    public function render()
    {
        $komponenList = WaTemplate::komponen()
            ->active()
            ->when($this->waTemplate?->exists, fn ($q) => $q->where('id', '!=', $this->waTemplate->id))
            ->orderBy('nama')
            ->get(['kode', 'nama', 'deskripsi']);

        $sampleSiswa = Siswa::query()
            ->where('status', 1)
            ->with('kelas')
            ->orderBy('nama')
            ->limit(25)
            ->get(['id', 'nama', 'nis', 'kelas_id']);

        return view('livewire.admin.wa-template.wa-template-form', [
            'placeholderGroups' => WaTemplate::availablePlaceholders(),
            'komponenList' => $komponenList,
            'sampleSiswa' => $sampleSiswa,
            'kategoriOptions' => [
                'tagihan' => 'Tagihan',
                'tabungan' => 'Tabungan',
                'autentikasi' => 'Autentikasi & Login',
                'umum' => 'Umum / Pengumuman',
                'komponen' => 'Komponen Global',
            ],
            'hasDefaultDefinition' => $this->waTemplate?->hasDefaultDefinition() ?? false,
            'isApiConfigured' => ! empty(config('whatsapp.WA_API_URL')) && config('whatsapp.WA_API_URL') !== 'https://api.whatsapp.com',
        ])->layout('components.admin-layout');
    }
}
