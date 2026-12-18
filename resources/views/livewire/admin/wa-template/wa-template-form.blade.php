<div>
    <x-slot name="title">{{ $waTemplate && $waTemplate->exists ? 'Edit Template WA: '.$waTemplate->nama : 'Buat Template Pesan WA Baru' }}</x-slot>

    <div class="mb-6 flex items-center justify-between flex-wrap gap-4">
        <div class="flex items-center gap-4">
            <flux:button variant="ghost" size="sm" icon="arrow-left" href="{{ route('admin.wa-template.index') }}" wire:navigate />
            <div>
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                    {{ $waTemplate && $waTemplate->exists ? 'Edit Template WA: '.$waTemplate->nama : 'Buat Template Pesan WA Baru' }}
                </h2>
                <p class="text-xs text-gray-500 dark:text-zinc-400">
                    Gunakan placeholder variabel atau komponen global untuk menyusun pesan WhatsApp yang dinamis
                </p>
            </div>
        </div>

        @if($waTemplate && $waTemplate->exists && $hasDefaultDefinition)
            <flux:button
                variant="outline"
                size="sm"
                icon="arrow-uturn-left"
                wire:click="resetToDefault"
            >
                Muat Isi Bawaan
            </flux:button>
        @endif
    </div>

    <div
        class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start"
        x-data="{
            insertAtCursor(text) {
                const el = this.$refs.kontenTextarea;
                if (!el) return;
                const start = el.selectionStart ?? el.value.length;
                const end = el.selectionEnd ?? el.value.length;
                const updated = el.value.substring(0, start) + text + el.value.substring(end);
                el.value = updated;
                $wire.set('konten', updated);
                this.$nextTick(() => {
                    el.focus();
                    const pos = start + text.length;
                    el.setSelectionRange(pos, pos);
                });
            },
            wrapSelection(prefix, suffix = prefix) {
                const el = this.$refs.kontenTextarea;
                if (!el) return;
                const start = el.selectionStart ?? 0;
                const end = el.selectionEnd ?? 0;
                const selected = el.value.substring(start, end) || 'teks';
                const replacement = prefix + selected + suffix;
                const updated = el.value.substring(0, start) + replacement + el.value.substring(end);
                el.value = updated;
                $wire.set('konten', updated);
                this.$nextTick(() => {
                    el.focus();
                    el.setSelectionRange(start + prefix.length, start + prefix.length + selected.length);
                });
            }
        }"
    >
        <!-- Kolom Kiri: Form Editor -->
        <div class="xl:col-span-7 bg-white dark:bg-gray-800 shadow-sm sm:rounded-xl border border-gray-200/80 dark:border-zinc-700/80 p-6">
            <form wire:submit="save" class="space-y-5">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <flux:field>
                        <flux:label>Nama Template <span class="text-red-500">*</span></flux:label>
                        <flux:input wire:model.live.debounce.300ms="nama" placeholder="Misal: Pengingat Tunggakan Bulanan" />
                        <flux:error name="nama" />
                    </flux:field>

                    <flux:field>
                        <flux:label>
                            Kode Unik <span class="text-red-500">*</span>
                            @if($is_system)
                                <span class="text-[11px] font-normal text-amber-600 dark:text-amber-400 ml-1">(Terkunci - Sistem)</span>
                            @endif
                        </flux:label>
                        <flux:input
                            wire:model="kode"
                            placeholder="misal: tagihan.pengingat"
                            class="font-mono text-sm"
                            :readonly="$is_system"
                            :disabled="$is_system"
                        />
                        <flux:error name="kode" />
                    </flux:field>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <flux:field>
                        <flux:label>Tipe Template</flux:label>
                        <flux:select wire:model.live="tipe" :disabled="$is_system">
                            <flux:select.option value="pesan">Template Pesan Utama</flux:select.option>
                            <flux:select.option value="komponen">Komponen Global (Header/Footer/Blok)</flux:select.option>
                        </flux:select>
                        <flux:error name="tipe" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Kategori <span class="text-red-500">*</span></flux:label>
                        <flux:select wire:model="kategori">
                            @foreach($kategoriOptions as $katVal => $katLabel)
                                <flux:select.option value="{{ $katVal }}">{{ $katLabel }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="kategori" />
                    </flux:field>
                </div>

                <flux:field>
                    <flux:label>Deskripsi / Kapan Digunakan</flux:label>
                    <flux:input wire:model="deskripsi" placeholder="Jelaskan secara singkat kegunaan template pesan ini..." />
                    <flux:error name="deskripsi" />
                </flux:field>

                <!-- Panel Sisipkan Variabel & Komponen -->
                <div class="rounded-xl border border-gray-200 dark:border-zinc-700 bg-gray-50/80 dark:bg-zinc-900/60 p-4 space-y-3">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-gray-600 dark:text-zinc-300">
                            Klik untuk Sisipkan ke Editor
                        </span>
                        <div class="flex items-center gap-1.5">
                            <button type="button" x-on:click="wrapSelection('*')" class="px-2 py-1 text-xs font-bold rounded bg-white dark:bg-zinc-800 border border-gray-200 dark:border-zinc-700 hover:bg-emerald-50 dark:hover:bg-zinc-700 cursor-pointer" title="Tebal WhatsApp">
                                *Tebal*
                            </button>
                            <button type="button" x-on:click="wrapSelection('_')" class="px-2 py-1 text-xs italic rounded bg-white dark:bg-zinc-800 border border-gray-200 dark:border-zinc-700 hover:bg-emerald-50 dark:hover:bg-zinc-700 cursor-pointer" title="Miring WhatsApp">
                                _Miring_
                            </button>
                            <button type="button" x-on:click="wrapSelection('~')" class="px-2 py-1 text-xs line-through rounded bg-white dark:bg-zinc-800 border border-gray-200 dark:border-zinc-700 hover:bg-emerald-50 dark:hover:bg-zinc-700 cursor-pointer" title="Coret WhatsApp">
                                ~Coret~
                            </button>
                        </div>
                    </div>

                    @if($tipe === 'pesan' && $komponenList->isNotEmpty())
                        <div>
                            <div class="text-[11px] font-semibold text-indigo-700 dark:text-indigo-400 mb-1.5">
                                Komponen Global (Otomatis mengikuti perubahan di modul Komponen):
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($komponenList as $komp)
                                    @php
                                        $shortTag = '{@'.str_replace('komponen.', '', $komp->kode).'}';
                                    @endphp
                                    <button
                                        type="button"
                                        x-on:click="insertAtCursor('{{ $shortTag }}')"
                                        title="{{ $komp->nama }} — {{ $komp->deskripsi }}"
                                        class="px-2 py-1 rounded-md text-[11px] font-mono font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800 transition cursor-pointer"
                                    >
                                        {{ $shortTag }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @foreach($placeholderGroups as $groupName => $vars)
                        <div>
                            <div class="text-[11px] font-semibold text-gray-500 dark:text-zinc-400 mb-1.5">{{ $groupName }}:</div>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($vars as $varKey => $varDesc)
                                    <button
                                        type="button"
                                        x-on:click="insertAtCursor('{{ '{'.$varKey.'}' }}')"
                                        title="{{ $varDesc }}"
                                        class="px-2 py-1 rounded-md text-[11px] font-mono bg-white text-emerald-700 border border-emerald-200 hover:bg-emerald-50 dark:bg-zinc-800 dark:text-emerald-300 dark:border-zinc-700 transition cursor-pointer"
                                    >
                                        &#123;{{ $varKey }}&#125;
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Textarea Konten -->
                <flux:field>
                    <div class="flex items-center justify-between">
                        <flux:label>Konten Pesan WhatsApp <span class="text-red-500">*</span></flux:label>
                        <span class="text-[11px] text-gray-400">{{ mb_strlen($konten) }} karakter</span>
                    </div>
                    <textarea
                        x-ref="kontenTextarea"
                        wire:model.live.debounce.250ms="konten"
                        rows="11"
                        placeholder="Tuliskan isi pesan WhatsApp..."
                        class="w-full rounded-xl border border-gray-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3.5 py-2.5 text-sm font-mono text-gray-800 dark:text-zinc-100 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none leading-relaxed"
                    ></textarea>
                    <flux:error name="konten" />
                </flux:field>

                <!-- Status Toggle -->
                <div class="p-4 rounded-xl bg-gray-50 dark:bg-zinc-900/60 border border-gray-200/70 dark:border-zinc-700/70 flex items-center justify-between gap-4">
                    <div>
                        <div class="font-semibold text-sm text-gray-800 dark:text-zinc-200">Status Aktif Template</div>
                        <div class="text-xs text-gray-500 dark:text-zinc-400">
                            Jika dinonaktifkan, pesan dari template ini tidak akan dikirim oleh sistem.
                        </div>
                    </div>
                    <flux:checkbox wire:model="is_active" label="Aktif" />
                </div>

                <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100 dark:border-zinc-700">
                    <flux:button variant="ghost" href="{{ route('admin.wa-template.index') }}" wire:navigate>Batal</flux:button>
                    <flux:button type="submit" variant="primary" icon="check">
                        {{ $waTemplate && $waTemplate->exists ? 'Simpan Perubahan' : 'Buat Template' }}
                    </flux:button>
                </div>
            </form>
        </div>

        <!-- Kolom Kanan: Live WhatsApp Preview & Uji Kirim -->
        <div class="xl:col-span-5 space-y-6 xl:sticky xl:top-6">
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-xl border border-gray-200/80 dark:border-zinc-700/80 p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="font-bold text-base text-gray-900 dark:text-white flex items-center gap-2">
                        <flux:icon name="eye" class="size-5 text-emerald-600" />
                        <span>Pratinjau Live WhatsApp</span>
                    </h3>
                    <span class="text-[11px] text-gray-400">Pembaruan otomatis</span>
                </div>

                <flux:select wire:model.live="previewSiswaId" label="Sumber Data Pratinjau">
                    <flux:select.option value="">Data Contoh Simulasi (Dummy)</flux:select.option>
                    @foreach($sampleSiswa as $s)
                        <flux:select.option value="{{ $s->id }}">{{ $s->nama }} ({{ $s->kelas?->nama ?? '-' }})</flux:select.option>
                    @endforeach
                </flux:select>

                <!-- Mockup WhatsApp Screen -->
                <div class="rounded-2xl overflow-hidden border border-emerald-900/20 shadow-md">
                    <div class="bg-[#075E54] text-white px-4 py-2.5 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <div class="size-8 rounded-full bg-emerald-400/20 flex items-center justify-center font-bold text-xs">WA</div>
                            <div>
                                <div class="text-sm font-semibold leading-tight">{{ config('custom.app.singkatan', 'SAKU') }} Resmi</div>
                                <div class="text-[10px] text-emerald-100">online</div>
                            </div>
                        </div>
                        <span class="text-[10px] px-2 py-0.5 rounded bg-black/20 font-mono">{{ $kode ?: 'preview' }}</span>
                    </div>

                    <div class="bg-[#EFEAE2] dark:bg-zinc-900 p-4 min-h-[240px] max-h-[420px] overflow-y-auto">
                        @if(trim($this->previewMessage) !== '')
                            <div class="bg-white dark:bg-zinc-800 text-gray-800 dark:text-zinc-100 rounded-2xl rounded-tl-none px-4 py-3 shadow-xs text-sm leading-relaxed break-words">
                                {!! \App\Services\WhatsappService::formatPreviewHtml($this->previewMessage) !!}
                                <div class="text-[10px] text-gray-400 text-right mt-2">{{ now()->format('H:i') }} ✓✓</div>
                            </div>
                        @else
                            <div class="text-center text-xs text-gray-500 py-10">
                                Pratinjau pesan akan tampil di sini saat Anda mengetik konten template.
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Uji Kirim WhatsApp -->
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-xl border border-gray-200/80 dark:border-zinc-700/80 p-5 space-y-3">
                <h3 class="font-bold text-sm text-gray-900 dark:text-white flex items-center gap-2">
                    <flux:icon name="paper-airplane" class="size-4 text-emerald-600" />
                    <span>Uji Kirim Pesan ke WhatsApp</span>
                </h3>
                <p class="text-xs text-gray-500 dark:text-zinc-400">
                    Kirim hasil pratinjau pesan saat ini ke nomor uji coba melalui gateway WA API.
                    @if(app()->environment('local'))
                        <span class="text-amber-600 dark:text-amber-400 font-medium">(Mode lokal otomatis diarahkan ke WHATSAPP_TEST_NUMBER)</span>
                    @endif
                </p>

                @if(!$isApiConfigured)
                    <flux:callout variant="warning">
                        <span class="text-xs">WA_API_URL belum dikonfigurasi pada file <code>.env</code>. Pengiriman langsung hanya berfungsi jika API Gateway WhatsApp aktif.</span>
                    </flux:callout>
                @endif

                <div class="flex items-start gap-2">
                    <div class="flex-1">
                        <flux:input wire:model="testNumber" placeholder="6281234567890" />
                        <flux:error name="testNumber" />
                    </div>
                    <flux:button type="button" wire:click="sendTestWa" variant="outline" icon="paper-airplane" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="sendTestWa">Kirim Tes</span>
                        <span wire:loading wire:target="sendTestWa">Mengirim...</span>
                    </flux:button>
                </div>
            </div>
        </div>
    </div>
</div>
