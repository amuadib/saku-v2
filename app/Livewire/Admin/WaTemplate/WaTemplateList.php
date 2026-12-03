<?php

namespace App\Livewire\Admin\WaTemplate;

use App\Models\Siswa;
use App\Models\WaTemplate;
use App\Services\WhatsappService;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class WaTemplateList extends Component
{
    use WithPagination;

    public string $search = '';

    public string $filterTipe = '';

    public string $filterKategori = '';

    public string $filterStatus = '';

    public bool $showPreviewModal = false;

    public ?string $previewTitle = null;

    public ?string $previewKode = null;

    public string $previewContent = '';

    public ?string $previewSiswaId = null;

    public ?string $previewTemplateId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', WaTemplate::class);
        WaTemplate::ensureDefaultsExist();
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'filterTipe', 'filterKategori', 'filterStatus'], true)) {
            $this->resetPage();
        }
    }

    public function updatedPreviewSiswaId(): void
    {
        if ($this->previewTemplateId) {
            $this->openPreview($this->previewTemplateId);
        }
    }

    public function syncDefaults(): void
    {
        Gate::authorize('create', WaTemplate::class);
        $created = WaTemplate::ensureDefaultsExist();

        if ($created > 0) {
            Flux::toast("{$created} template bawaan berhasil ditambahkan.");
        } else {
            Flux::toast('Semua template bawaan sudah lengkap tersedia.', variant: 'info');
        }
    }

    public function toggleStatus(string $id): void
    {
        $template = WaTemplate::findOrFail($id);
        Gate::authorize('update', $template);

        $template->is_active = ! $template->is_active;
        $template->save();

        Flux::toast(
            'Template "'.$template->nama.'" '.($template->is_active ? 'diaktifkan.' : 'dinonaktifkan.')
        );
    }

    public function resetDefault(string $id): void
    {
        $template = WaTemplate::findOrFail($id);
        Gate::authorize('update', $template);

        if ($template->resetToDefault()) {
            Flux::toast('Template "'.$template->nama.'" berhasil dikembalikan ke versi bawaan.');
        } else {
            Flux::toast('Template ini merupakan template kustom tanpa versi bawaan.', variant: 'warning');
        }
    }

    public function duplicate(string $id): void
    {
        $source = WaTemplate::findOrFail($id);
        Gate::authorize('create', WaTemplate::class);

        $baseKode = Str::slug(str_replace('.', '-', $source->kode), '_').'_copy';
        $kode = $baseKode;
        $counter = 1;
        while (WaTemplate::where('kode', $kode)->exists()) {
            $counter++;
            $kode = $baseKode.'_'.$counter;
        }

        $copy = WaTemplate::create([
            'kode' => $kode,
            'nama' => $source->nama.' (Salinan)',
            'kategori' => $source->kategori,
            'tipe' => $source->tipe,
            'deskripsi' => $source->deskripsi,
            'konten' => $source->konten,
            'variabel_tersedia' => $source->variabel_tersedia,
            'is_system' => false,
            'is_active' => true,
        ]);

        session()->flash('message', 'Template berhasil diduplikasi sebagai "'.$copy->nama.'".');
        $this->redirect(route('admin.wa-template.edit', $copy->id), navigate: true);
    }

    public function openPreview(string $id): void
    {
        $template = WaTemplate::findOrFail($id);
        Gate::authorize('view', $template);

        $siswa = $this->previewSiswaId
            ? Siswa::with(['kelas', 'auth', 'tabungan.kas'])->find($this->previewSiswaId)
            : null;

        $this->previewTemplateId = $template->id;
        $this->previewTitle = $template->nama;
        $this->previewKode = $template->kode;
        $this->previewContent = WhatsappService::previewTemplate($template->konten, $siswa);
        $this->showPreviewModal = true;
    }

    public function delete(string $id): void
    {
        $template = WaTemplate::findOrFail($id);
        Gate::authorize('delete', $template);

        $nama = $template->nama;
        $template->delete();

        Flux::toast('Template "'.$nama.'" berhasil dihapus.');
    }

    public function render()
    {
        $templates = WaTemplate::query()
            ->when($this->search !== '', function ($q): void {
                $q->where(function ($sub): void {
                    $sub->where('nama', 'like', '%'.$this->search.'%')
                        ->orWhere('kode', 'like', '%'.$this->search.'%')
                        ->orWhere('konten', 'like', '%'.$this->search.'%')
                        ->orWhere('deskripsi', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->filterTipe !== '', fn ($q) => $q->where('tipe', $this->filterTipe))
            ->when($this->filterKategori !== '', fn ($q) => $q->where('kategori', $this->filterKategori))
            ->when($this->filterStatus !== '', fn ($q) => $q->where('is_active', (bool) $this->filterStatus))
            ->orderByRaw("CASE WHEN tipe = 'pesan' THEN 0 ELSE 1 END")
            ->orderBy('kategori')
            ->orderBy('nama')
            ->paginate(12);

        $kategoris = WaTemplate::query()->distinct()->pluck('kategori')->filter()->sort()->values();

        $stats = [
            'totalPesan' => WaTemplate::pesan()->count(),
            'totalKomponen' => WaTemplate::komponen()->count(),
            'totalAktif' => WaTemplate::active()->count(),
            'notifAktif' => (bool) config('whatsapp.WHATSAPP_NOTIFICATION'),
        ];

        $sampleSiswa = Siswa::query()
            ->where('status', 1)
            ->with('kelas')
            ->orderBy('nama')
            ->limit(25)
            ->get(['id', 'nama', 'nis', 'kelas_id']);

        return view('livewire.admin.wa-template.wa-template-list', [
            'templates' => $templates,
            'kategoris' => $kategoris,
            'stats' => $stats,
            'sampleSiswa' => $sampleSiswa,
        ])->layout('components.admin-layout');
    }
}
