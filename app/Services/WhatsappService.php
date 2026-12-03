<?php

namespace App\Services;

use App\Models\Siswa;
use App\Models\WaTemplate;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\BadResponseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

class WhatsappService
{
    public static function getSessionId(mixed $siswa): string
    {
        $kelasNama = (string) ($siswa?->kelas?->nama ?? '');

        return match (substr($kelasNama, 0, 1)) {
            '1', '2' => 'MU1',
            '5', '6' => 'MU3',
            default => 'MU2',
        };
    }

    public static function prosesPesan(mixed $siswa, array $data, string $jenis): string
    {
        $testMessage = app()->environment('local')
            ? "---TES PENGIRIMAN WHATSAPP MOHON DIABAIKAN JIKA DITERIMA---\n"
            : '';

        $resolved = self::resolveTemplate($jenis);

        if ($resolved === null) {
            // Fallback terakhir ke format legacy apabila ada key custom yang hanya ada di config('whatsapp.template')
            $legacyBody = Arr::get(config('whatsapp.template', []), $jenis);
            if (! is_string($legacyBody) || trim($legacyBody) === '') {
                return '';
            }

            $context = self::buildStudentContext($siswa, $data);

            return $testMessage.self::renderTemplateContent($legacyBody, $context);
        }

        if (! $resolved['active']) {
            return '';
        }

        $context = self::buildStudentContext($siswa, $data);
        $rendered = self::renderTemplateContent($resolved['konten'], $context);

        if ($rendered === '') {
            return '';
        }

        return $testMessage.$rendered;
    }

    /**
     * Render pratinjau pesan WA untuk halaman editor/daftar template.
     *
     * @param  array<string, string|int|float>  $overrides
     */
    public static function previewTemplate(string $rawTemplate, ?Siswa $siswa = null, array $overrides = []): string
    {
        $context = self::buildPreviewContext($siswa, $overrides);

        return self::renderTemplateContent($rawTemplate, $context);
    }

    /**
     * Format teks pesan WhatsApp menjadi HTML aman untuk pratinjau UI (*bold*, _italic_, ~strike~).
     */
    public static function formatPreviewHtml(string $plainText): string
    {
        $escaped = e($plainText);
        $formatted = preg_replace('/\*([^\*\r\n]+)\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
        $formatted = preg_replace('/(?<!\w)_([^_\r\n]+)_(?!\w)/', '<em>$1</em>', $formatted) ?? $formatted;
        $formatted = preg_replace('/~([^~\r\n]+)~/', '<del>$1</del>', $formatted) ?? $formatted;

        return nl2br($formatted);
    }

    /**
     * Render konten mentah template: ekspansi komponen {@...}, substitusi variabel {...}, dan rapikan spasi berlebih.
     *
     * @param  array<string, mixed>  $context
     */
    public static function renderTemplateContent(string $rawTemplate, array $context): string
    {
        $expanded = self::expandComponents($rawTemplate, $context);
        $substituted = self::prosesTemplate($context, $expanded);

        // Rapikan baris kosong beruntun (> 2 baris) akibat komponen opsional yang kosong
        $normalized = preg_replace("/\r\n|\r/", "\n", $substituted) ?? $substituted;
        $normalized = preg_replace("/\n{3,}/", "\n\n", $normalized) ?? $normalized;

        return trim($normalized);
    }

    /**
     * Ekspansi tag komponen {@kode} secara rekursif dengan proteksi siklus tak terbatas.
     *
     * @param  array<string, mixed>  $context
     * @param  array<int, string>  $visited
     */
    public static function expandComponents(string $template, array $context, array $visited = []): string
    {
        return preg_replace_callback('/\{@([a-zA-Z0-9_.-]+)\}/', function (array $matches) use ($context, $visited): string {
            $token = $matches[1];
            $candidateKodes = str_contains($token, '.')
                ? [$token, 'komponen.'.$token]
                : ['komponen.'.$token, $token];

            foreach ($candidateKodes as $kode) {
                if (in_array($kode, $visited, true)) {
                    return '';
                }

                // Kondisi khusus: magic_link disembunyikan jika siswa belum memiliki akun/link
                if ($kode === 'komponen.magic_link' && trim((string) ($context['magic_link'] ?? '')) === '') {
                    return '';
                }

                // Kondisi khusus: tabungan_daftar disembunyikan jika siswa tidak memiliki data tabungan
                if (
                    $kode === 'komponen.tabungan_daftar'
                    && empty($context['_has_tabungan'])
                    && trim((string) ($context['tabungan.rincian'] ?? '')) === ''
                ) {
                    return '';
                }

                $resolved = self::resolveTemplate($kode);
                if ($resolved !== null) {
                    if (! $resolved['active']) {
                        return '';
                    }

                    return self::expandComponents(
                        $resolved['konten'],
                        $context,
                        array_merge($visited, [$kode])
                    );
                }
            }

            return '';
        }, $template) ?? $template;
    }

    public static function prosesTemplate(array $data, string $template): string
    {
        return preg_replace_callback('/\{([a-zA-Z0-9_.-]+)\}/', function (array $matches) use ($data): string {
            $varname = $matches[1];

            if (! array_key_exists($varname, $data)) {
                return '';
            }

            $value = $data[$varname];
            if (is_array($value)) {
                return (string) ($value['nama'] ?? '');
            }

            return (string) ($value ?? '');
        }, $template) ?? $template;
    }

    /**
     * Resolusi definisi template berdasarkan kode: DB (cache) -> config defaults.
     *
     * @return array{active: bool, konten: string, tipe: string}|null
     */
    public static function resolveTemplate(string $kode): ?array
    {
        $cached = WaTemplate::getCachedMap();
        $model = $cached->get($kode);

        if ($model instanceof WaTemplate) {
            return [
                'active' => (bool) $model->is_active,
                'konten' => (string) $model->konten,
                'tipe' => (string) $model->tipe,
            ];
        }

        $defaults = config('whatsapp.template_defaults', []);
        $default = $defaults[$kode] ?? null;
        if (is_array($default) && isset($default['konten'])) {
            return [
                'active' => true,
                'konten' => (string) $default['konten'],
                'tipe' => (string) ($default['tipe'] ?? 'pesan'),
            ];
        }

        return null;
    }

    /**
     * Bangun konteks variabel lengkap dari model Siswa + data spesifik pengirim.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function buildStudentContext(mixed $siswa, array $data = []): array
    {
        $lembagaId = $siswa?->lembaga_id;
        $lembagaConfig = $lembagaId ? (config('custom.lembaga.'.$lembagaId) ?? []) : [];
        $lembagaNama = $lembagaConfig['nama'] ?? (config('custom.app.singkatan') ?? config('app.name'));
        $lembagaSingkatan = $lembagaConfig['singkatan'] ?? ($lembagaConfig['alias'] ?? $lembagaNama);

        $magicLink = '';
        if ($siswa && $siswa->auth) {
            $magicLink = $siswa->auth->getMagicLoginUrl();
        }

        $tabunganRincian = $data['tabungan.rincian'] ?? '';
        $tabunganTotal = $data['tabungan.total'] ?? 'Rp 0';
        $hasTabungan = trim((string) $tabunganRincian) !== '';

        if (! $hasTabungan && $siswa instanceof Siswa) {
            $tabungans = $siswa->relationLoaded('tabungan')
                ? $siswa->tabungan
                : $siswa->tabungan()->with('kas')->get();

            if ($tabungans->isNotEmpty()) {
                $hasTabungan = true;
                $totalTabungan = 0;
                $rincian = '';
                $no = 1;
                foreach ($tabungans as $t) {
                    $kasNama = $t->kas?->nama ?? 'Tabungan';
                    $rincian .= $no.'. '.$kasNama.'. Saldo Rp '.number_format((float) $t->saldo, 0, ',', '.').PHP_EOL;
                    $totalTabungan += (float) $t->saldo;
                    $no++;
                }
                $tabunganRincian = $rincian;
                $tabunganTotal = 'Rp '.number_format($totalTabungan, 0, ',', '.');
            }
        }

        $base = [
            'siswa.nama' => (string) ($siswa?->nama ?? 'Siswa'),
            'siswa.nis' => (string) ($siswa?->nis ?? '-'),
            'siswa.nisn' => (string) ($siswa?->nisn ?? '-'),
            'siswa.kelas' => (string) ($siswa?->kelas?->nama ?? '-'),
            'lembaga' => (string) $lembagaNama,
            'lembaga.nama' => (string) $lembagaNama,
            'lembaga.singkatan' => (string) $lembagaSingkatan,
            'kontak.nama' => (string) ($lembagaConfig['kontak'] ?? 'Bagian TU'),
            'kontak.telp' => (string) ($lembagaConfig['telp'] ?? '-'),
            'magic_link' => $magicLink,
            'tabungan.rincian' => $tabunganRincian,
            'tabungan.total' => $tabunganTotal,
            'tanggal' => now()->translatedFormat('d F Y'),
            'tahun' => date('Y'),
            '_has_tabungan' => $hasTabungan,
        ];

        return array_merge($base, array_filter($data, fn ($value): bool => $value !== null));
    }

    /**
     * Bangun konteks contoh untuk pratinjau di halaman manajemen template WA.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function buildPreviewContext(?Siswa $siswa = null, array $overrides = []): array
    {
        if ($siswa !== null) {
            $siswa->loadMissing(['kelas', 'auth', 'tabungan.kas']);
            $base = self::buildStudentContext($siswa);
            if ($base['magic_link'] === '') {
                $base['magic_link'] = url('/m/demo/contoh-token');
            }
            if (! $base['_has_tabungan']) {
                $base['tabungan.rincian'] = "1. Tabungan Wajib. Saldo Rp 250.000\n2. Tabungan Sekolah. Saldo Rp 150.000\n";
                $base['tabungan.total'] = 'Rp 400.000';
                $base['_has_tabungan'] = true;
            }
        } else {
            $firstLembaga = collect(config('custom.lembaga', []))->first() ?? [];
            $base = [
                'siswa.nama' => 'AHMAD FAUZI RAMADHAN',
                'siswa.nis' => '1024',
                'siswa.nisn' => '0123456789',
                'siswa.kelas' => '6A',
                'lembaga' => (string) ($firstLembaga['nama'] ?? 'SDI Miftahul Ulum Klemunan'),
                'lembaga.nama' => (string) ($firstLembaga['nama'] ?? 'SDI Miftahul Ulum Klemunan'),
                'lembaga.singkatan' => (string) ($firstLembaga['singkatan'] ?? 'SDI'),
                'kontak.nama' => (string) ($firstLembaga['kontak'] ?? 'B. Latif (0857-0844-8279)'),
                'kontak.telp' => (string) ($firstLembaga['telp'] ?? '089697110580'),
                'magic_link' => url('/m/1024/contoh-token-login'),
                'tabungan.rincian' => "1. Tabungan Wajib. Saldo Rp 250.000\n2. Tabungan Sekolah. Saldo Rp 150.000\n",
                'tabungan.total' => 'Rp 400.000',
                'tanggal' => now()->translatedFormat('d F Y'),
                'tahun' => date('Y'),
                '_has_tabungan' => true,
            ];
        }

        $samplePlaceholders = [
            'tagihan.keterangan' => 'SPP Bulan '.now()->translatedFormat('F Y'),
            'tagihan.jumlah' => 'Rp 150.000',
            'tagihan.rincian' => "1. SPP Bulan Oktober: Rp 150.000\n2. Buku LKS Semester 1: Rp 85.000\n",
            'tagihan.total' => 'Rp 235.000',
            'tagihan.status' => 'LUNAS',
            'tabungan.potongan' => 'Rp 10.000',
        ];

        return array_merge($base, $samplePlaceholders, $overrides);
    }

    public static function kirimWa(
        ?string $nomor = '',
        ?string $pesan = '',
        ?array $kumpulan_pesan = [],
        ?string $sessionId = null,
        ?string $nama = null
    ) {
        if (config('whatsapp.WA_API_URL') == '') {
            return [
                'status' => 'failed',
                'message' => 'API Whatsapp belum diaktifkan',
            ];
        }
        $nomor = app()->environment('local') ? config('whatsapp.WHATSAPP_TEST_NUMBER') : $nomor;
        $client = new Client([
            'base_uri' => config('whatsapp.WA_API_URL'),
            'verify' => false,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
        ]);
        $body = [
            'token' => config('whatsapp.WA_API_TOKEN'),
        ];
        if (count($kumpulan_pesan) > 0) {
            $body = array_merge($body, [
                'data' => json_encode($kumpulan_pesan),
            ]);
        } else {
            $body = array_merge($body, [
                'name' => $nama,
                'number' => $nomor,
                'message' => $pesan,
                'sessionId' => $sessionId,
            ]);
        }

        try {
            $response = $client->post('/api/message/send', ['body' => json_encode($body)]);
        } catch (BadResponseException $e) {
            return [
                'status' => 'failed',
                'message' => 'Error: '.$e->getMessage(),
            ];
        }

        $response_json = $response->getBody()->getContents();
        $response_arr = json_decode($response_json, true);
        Log::info('['.date('Y-m-d H:i:s').'] Mengirim pesan ke '.$nomor.' dengan sessionId '.$sessionId.'. Response: '.$response_json);
        if ($response_arr == null) {
            Log::error('['.date('Y-m-d H:i:s').'] Gagal mengirim pesan');

            return [
                'status' => 'failed',
                'message' => 'Gagal mengirim pesan',
            ];
        }

        if ($response_arr['error']) {
            return [
                'status' => 'failed',
                'message' => $response_arr['message'],
            ];
        }

        return [
            'status' => 'success',
            'message' => 'Sukses mengirim pesan ke '.$nomor,
        ];
    }
}
