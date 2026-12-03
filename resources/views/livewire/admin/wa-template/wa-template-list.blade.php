<div>
    <x-slot name="header">
        <div class="flex justify-between items-center flex-wrap gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                    Template Pesan WhatsApp
                </h2>
                <p class="text-sm text-gray-500 dark:text-zinc-400">
                    Kelola format pesan notifikasi otomatis & komponen global (header/footer) untuk WhatsApp
                </p>
            </div>
            <div class="flex items-center gap-2">
                <flux:button variant="outline" icon="arrow-path" wire:click="syncDefaults" wire:loading.attr="disabled">
                    Muat Bawaan
                </flux:button>
                <flux:button variant="primary" icon="plus" href="{{ route('admin.wa-template.create') }}" wire:navigate>
                    Buat Template Baru
                </flux:button>
            </div>
        </div>
    </x-slot>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white dark:bg-zinc-800/80 border border-gray-200 dark:border-zinc-700/80 rounded-xl p-4 shadow-xs">
            <div class="text-xs text-gray-500 dark:text-zinc-400 font-medium">Template Pesan</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ $stats['totalPesan'] }}</div>
        </div>
        <div class="bg-white dark:bg-zinc-800/80 border border-gray-200 dark:border-zinc-700/80 rounded-xl p-4 shadow-xs">
            <div class="text-xs text-gray-500 dark:text-zinc-400 font-medium">Komponen Global</div>
            <div class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1">{{ $stats['totalKomponen'] }}</div>
        </div>
        <div class="bg-white dark:bg-zinc-800/80 border border-gray-200 dark:border-zinc-700/80 rounded-xl p-4 shadow-xs">
            <div class="text-xs text-gray-500 dark:text-zinc-400 font-medium">Status Aktif</div>
            <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1">{{ $stats['totalAktif'] }}</div>
        </div>
        <div class="bg-white dark:bg-zinc-800/80 border border-gray-200 dark:border-zinc-700/80 rounded-xl p-4 shadow-xs">
            <div class="text-xs text-gray-500 dark:text-zinc-400 font-medium">Gateway Notifikasi WA</div>
            <div class="mt-2 flex items-center gap-2">
                @if($stats['notifAktif'])
                    <flux:badge color="emerald" size="sm">Otomatis Aktif</flux:badge>
                @else
                    <flux:badge color="amber" size="sm">Nonaktif (.env)</flux:badge>
                @endif
            </div>
        </div>
    </div>

    <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-xl border border-gray-200/80 dark:border-zinc-700/80 mb-6">
        <div class="p-6">
            <!-- Filter Bar -->
            <div class="mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari nama, kode, atau isi pesan..." icon="magnifying-glass" clearable />

                <flux:select wire:model.live="filterTipe">
                    <flux:select.option value="">Semua Tipe</flux:select.option>
                    <flux:select.option value="pesan">Template Pesan</flux:select.option>
                    <flux:select.option value="komponen">Komponen Global</flux:select.option>
                </flux:select>

                <flux:select wire:model.live="filterKategori">
                    <flux:select.option value="">Semua Kategori</flux:select.option>
                    @foreach($kategoris as $kat)
                        <flux:select.option value="{{ $kat }}">{{ ucfirst($kat) }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="filterStatus">
                    <flux:select.option value="">Semua Status</flux:select.option>
                    <flux:select.option value="1">Aktif</flux:select.option>
                    <flux:select.option value="0">Nonaktif</flux:select.option>
                </flux:select>
            </div>

            @if (session()->has('message'))
                <flux:callout variant="success" class="mb-4">
                    {{ session('message') }}
                </flux:callout>
            @endif

            <x-responsive-view>
                <x-slot:desktop>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Template & Kode</flux:table.column>
                            <flux:table.column>Tipe / Kategori</flux:table.column>
                            <flux:table.column>Cuplikan Konten</flux:table.column>
                            <flux:table.column>Status</flux:table.column>
                            <flux:table.column class="text-right">Aksi</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($templates as $tpl)
                                <flux:table.row wire:key="tpl-{{ $tpl->id }}">
                                    <flux:table.cell>
                                        <div class="font-semibold text-gray-900 dark:text-white flex items-center gap-2 flex-wrap">
                                            <span>{{ $tpl->nama }}</span>
                                            @if($tpl->is_system)
                                                <flux:badge color="zinc" size="sm">Sistem</flux:badge>
                                            @else
                                                <flux:badge color="sky" size="sm">Kustom</flux:badge>
                                            @endif
                                        </div>
                                        <div class="mt-1 flex items-center gap-2 flex-wrap">
                                            <code class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-zinc-700 text-[11px] font-mono text-emerald-700 dark:text-emerald-300">{{ $tpl->kode }}</code>
                                            @if($tpl->tipe === 'komponen')
                                                <span class="text-[11px] text-gray-400 dark:text-zinc-400">Tag: <code class="font-mono">&#123;&#64;{{ str_replace('komponen.', '', $tpl->kode) }}&#125;</code></span>
                                            @endif
                                        </div>
                                        @if($tpl->deskripsi)
                                            <div class="text-xs text-gray-500 dark:text-zinc-400 mt-1 line-clamp-1">
                                                {{ $tpl->deskripsi }}
                                            </div>
                                        @endif
                                    </flux:table.cell>

                                    <flux:table.cell>
                                        <div class="flex flex-col gap-1 items-start">
                                            @if($tpl->tipe === 'komponen')
                                                <flux:badge color="indigo" size="sm">Komponen</flux:badge>
                                            @else
                                                <flux:badge color="emerald" size="sm">Pesan</flux:badge>
                                            @endif
                                            <span class="text-xs text-gray-500 dark:text-zinc-400">{{ ucfirst($tpl->kategori) }}</span>
                                        </div>
                                    </flux:table.cell>

                                    <flux:table.cell>
                                        <div class="text-xs text-gray-600 dark:text-zinc-300 font-mono whitespace-pre-line line-clamp-2 max-w-md bg-gray-50 dark:bg-zinc-900/60 px-2.5 py-1.5 rounded-lg border border-gray-100 dark:border-zinc-700/70">
                                            {{ \Illuminate\Support\Str::limit($tpl->konten, 110) }}
                                        </div>
                                    </flux:table.cell>

                                    <flux:table.cell>
                                        <button type="button" wire:click="toggleStatus('{{ $tpl->id }}')" class="cursor-pointer" title="Klik untuk ubah status">
                                            @if($tpl->is_active)
                                                <flux:badge color="emerald" size="sm">Aktif</flux:badge>
                                            @else
                                                <flux:badge color="red" size="sm">Nonaktif</flux:badge>
                                            @endif
                                        </button>
                                    </flux:table.cell>

                                    <flux:table.cell class="text-right">
                                        <div class="inline-flex items-center gap-1 justify-end">
                                            <flux:button size="sm" variant="ghost" icon="eye" wire:click="openPreview('{{ $tpl->id }}')" title="Pratinjau Pesan" />
                                            <flux:button size="sm" variant="ghost" icon="pencil-square" href="{{ route('admin.wa-template.edit', $tpl->id) }}" wire:navigate title="Edit Template" />
                                            <flux:button size="sm" variant="ghost" icon="document-duplicate" wire:click="duplicate('{{ $tpl->id }}')" title="Duplikat Template" />
                                            @if($tpl->is_system && $tpl->hasDefaultDefinition())
                                                <flux:button
                                                    size="sm"
                                                    variant="ghost"
                                                    icon="arrow-uturn-left"
                                                    wire:click="resetDefault('{{ $tpl->id }}')"
                                                    wire:confirm="Kembalikan konten template '{{ $tpl->nama }}' ke versi bawaan?"
                                                    title="Reset ke Bawaan"
                                                />
                                            @endif
                                            @if(!$tpl->is_system)
                                                <flux:button
                                                    size="sm"
                                                    variant="ghost"
                                                    icon="trash"
                                                    class="text-red-600 hover:text-red-700"
                                                    wire:click="delete('{{ $tpl->id }}')"
                                                    wire:confirm="Hapus template '{{ $tpl->nama }}'?"
                                                    title="Hapus Template"
                                                />
                                            @endif
                                        </div>
                                    </flux:table.cell>
                                </flux:table.row>
                            @empty
                                <flux:table.row>
                                    <flux:table.cell colspan="5" class="text-center py-8 text-gray-500 dark:text-zinc-400">
                                        Tidak ada template WhatsApp ditemukan.
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </x-slot:desktop>

                <x-slot:mobile>
                    @forelse ($templates as $tpl)
                        <x-mobile-card
                            :title="$tpl->nama"
                            :subtitle="$tpl->kode . ' • ' . ucfirst($tpl->kategori)"
                            :icon="$tpl->tipe === 'komponen' ? 'squares-2x2' : 'chat-bubble-left-ellipsis'"
                            :avatar-color="$tpl->tipe === 'komponen' ? 'indigo' : 'emerald'"
                            :badge="$tpl->is_active ? 'Aktif' : 'Nonaktif'"
                            :badge-color="$tpl->is_active ? 'emerald' : 'red'"
                        >
                            <div class="text-xs font-mono text-gray-600 dark:text-zinc-300 bg-gray-50 dark:bg-zinc-900/60 p-2.5 rounded-lg line-clamp-3">
                                {{ $tpl->konten }}
                            </div>

                            <x-slot:actions>
                                <flux:button size="sm" variant="outline" icon="eye" wire:click="openPreview('{{ $tpl->id }}')" class="flex-1">Pratinjau</flux:button>
                                <flux:button size="sm" variant="primary" icon="pencil-square" href="{{ route('admin.wa-template.edit', $tpl->id) }}" wire:navigate class="flex-1">Edit</flux:button>
                                <flux:button size="sm" variant="ghost" icon="document-duplicate" wire:click="duplicate('{{ $tpl->id }}')" />
                                @if(!$tpl->is_system)
                                    <flux:button size="sm" variant="ghost" icon="trash" class="text-red-600" wire:click="delete('{{ $tpl->id }}')" wire:confirm="Hapus template '{{ $tpl->nama }}'?" />
                                @endif
                            </x-slot:actions>
                        </x-mobile-card>
                    @empty
                        <div class="text-center py-8 text-gray-500 text-sm">Tidak ada template WhatsApp ditemukan.</div>
                    @endforelse
                </x-slot:mobile>
            </x-responsive-view>

            <div class="mt-4">
                {{ $templates->links() }}
            </div>
        </div>
    </div>

    <!-- Modal Pratinjau WhatsApp -->
    <flux:modal name="preview-wa-modal" wire:model="showPreviewModal" class="md:w-[560px] space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div>
                <flux:heading size="lg">Pratinjau Pesan WhatsApp</flux:heading>
                <div class="text-xs text-gray-500 dark:text-zinc-400 mt-0.5 flex items-center gap-2">
                    <span>{{ $previewTitle }}</span>
                    @if($previewKode)
                        <code class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-zinc-800 font-mono text-[11px]">{{ $previewKode }}</code>
                    @endif
                </div>
            </div>
        </div>

        <div>
            <flux:select wire:model.live="previewSiswaId" label="Gunakan Data Siswa (Opsional)">
                <flux:select.option value="">Contoh Data Simulasi (Dummy)</flux:select.option>
                @foreach($sampleSiswa as $s)
                    <flux:select.option value="{{ $s->id }}">{{ $s->nama }} ({{ $s->kelas?->nama ?? '-' }} - {{ $s->nis }})</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <!-- WhatsApp Bubble Container -->
        <div class="rounded-2xl overflow-hidden border border-emerald-900/20 shadow-md">
            <div class="bg-[#075E54] text-white px-4 py-2.5 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div class="size-8 rounded-full bg-emerald-400/20 flex items-center justify-center font-bold text-xs">WA</div>
                    <div>
                        <div class="text-sm font-semibold leading-tight">{{ config('custom.app.singkatan', 'SAKU') }} Bot</div>
                        <div class="text-[10px] text-emerald-100">Pratinjau Tampilan Pesan</div>
                    </div>
                </div>
            </div>
            <div class="bg-[#EFEAE2] dark:bg-zinc-900 p-4 max-h-[380px] overflow-y-auto">
                <div class="bg-white dark:bg-zinc-800 text-gray-800 dark:text-zinc-100 rounded-2xl rounded-tl-none px-4 py-3 shadow-xs text-sm leading-relaxed break-words max-w-[95%]">
                    {!! \App\Services\WhatsappService::formatPreviewHtml($previewContent) !!}
                    <div class="text-[10px] text-gray-400 text-right mt-1.5">{{ now()->format('H:i') }}</div>
                </div>
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
            @if($previewTemplateId)
                <flux:button variant="outline" icon="pencil-square" href="{{ route('admin.wa-template.edit', $previewTemplateId) }}" wire:navigate>
                    Edit Template
                </flux:button>
            @endif
            <flux:modal.close>
                <flux:button variant="primary">Tutup</flux:button>
            </flux:modal.close>
        </div>
    </flux:modal>
</div>
