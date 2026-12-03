<?php

$defaultTemplates = [
    /*
    |--------------------------------------------------------------------------
    | Komponen Global (Dapat disematkan ke dalam template dengan {@nama_komponen})
    |--------------------------------------------------------------------------
    */
    'komponen.header' => [
        'nama' => 'Header Standar Pesan',
        'kategori' => 'komponen',
        'tipe' => 'komponen',
        'deskripsi' => 'Salam pembuka resmi yang disematkan di awal pesan siswa aktif melalui tag {@header}.',
        'variabel_tersedia' => ['siswa.nama', 'siswa.nis', 'siswa.kelas', 'lembaga', 'lembaga.singkatan'],
        'konten' => "*Sistem Administrasi Keuangan (SAKU) {lembaga}*\n\n🗒️ Yth. Bapak/Ibu Wali siswa *{siswa.nama}*.",
    ],
    'komponen.header_alumni' => [
        'nama' => 'Header Khusus Alumni',
        'kategori' => 'komponen',
        'tipe' => 'komponen',
        'deskripsi' => 'Salam pembuka khusus untuk alumni melalui tag {@header_alumni}.',
        'variabel_tersedia' => ['siswa.nama', 'lembaga'],
        'konten' => "Assalaamu'alaikum Wr. Wb.\nSemoga dalam lindungan Allah SWT serta diberikan kesehatan selalu 🤲\n\n🏫 Berikut merupakan WA resmi sistem otomatis {lembaga} untuk para alumni.\n\nKami menginformasikan bahwasanya;\n\nAnanda yang bernama *{siswa.nama}*\n\n📋 Memiliki *daftar pembayaran yang belum dilunasi (tanggungan pembayaran)* selama masih bersekolah di {lembaga}.",
    ],
    'komponen.tabungan_daftar' => [
        'nama' => 'Blok Rincian Tabungan',
        'kategori' => 'komponen',
        'tipe' => 'komponen',
        'deskripsi' => 'Blok rincian saldo tabungan siswa melalui tag {@tabungan_daftar}. Otomatis disembunyikan jika siswa tidak memiliki tabungan.',
        'variabel_tersedia' => ['tabungan.rincian', 'tabungan.total'],
        'konten' => "🏫 Berikut rincian Tabungan ananda.\n\n{tabungan.rincian}Dengan Saldo total *{tabungan.total}*.",
    ],
    'komponen.penutup_umum' => [
        'nama' => 'Penutup Standar',
        'kategori' => 'komponen',
        'tipe' => 'komponen',
        'deskripsi' => 'Ucapan penutup singkat yang dipanggil melalui tag {@penutup_umum}.',
        'variabel_tersedia' => ['lembaga', 'kontak.nama', 'kontak.telp'],
        'konten' => 'Terima Kasih.',
    ],
    'komponen.penutup_bayar' => [
        'nama' => 'Penutup Pembayaran Lunas',
        'kategori' => 'komponen',
        'tipe' => 'komponen',
        'deskripsi' => 'Doa dan ucapan terima kasih setelah pembayaran tagihan melalui tag {@penutup_bayar}.',
        'variabel_tersedia' => ['lembaga'],
        'konten' => "Terima kasih kami sampaikan.\nSemoga Bapak/Ibu diberi rizki yang Lancar dan Barokah.",
    ],
    'komponen.penutup_daftar' => [
        'nama' => 'Penutup Informasi Tagihan',
        'kategori' => 'komponen',
        'tipe' => 'komponen',
        'deskripsi' => 'Informasi konfirmasi bagian TU dan bukti pembayaran cetak melalui tag {@penutup_daftar}.',
        'variabel_tersedia' => ['lembaga', 'kontak.nama', 'kontak.telp'],
        'konten' => "Apabila terdapat *kesalahan* mohon konfirmasi ke Bagian TU {lembaga} ({kontak.nama}).\nSelanjutnya tanda bukti pembayaran akan berupa Print Out (Kecuali Tahfid dan mobil).\nTerima Kasih",
    ],
    'komponen.penutup_alumni' => [
        'nama' => 'Penutup Khusus Alumni',
        'kategori' => 'komponen',
        'tipe' => 'komponen',
        'deskripsi' => 'Informasi penangguhan ijazah dan konfirmasi kantor bagi alumni melalui tag {@penutup_alumni}.',
        'variabel_tersedia' => ['lembaga', 'kontak.nama', 'kontak.telp'],
        'konten' => "🙏 Mohon maaf apabila masih ada tanggungan maka *ijazah masih kami tangguhkan* (belum bisa kami berikan).\n\n🖋️ Apabila terdapat kesalahan dalam jumlah ataupun hal² lain bisa segera konfirmasi di kantor {lembaga}.\n\nAtas perhatiannya kami sampaikan terima kasih dan mohon maaf.\n\nWassalaamu'alaikum Wr. Wb.",
    ],
    'komponen.magic_link' => [
        'nama' => 'Blok Tautan Login Siswa',
        'kategori' => 'komponen',
        'tipe' => 'komponen',
        'deskripsi' => 'Menampilkan link login otomatis ke portal siswa melalui tag {@magic_link}. Otomatis disembunyikan jika akun siswa belum tersedia.',
        'variabel_tersedia' => ['magic_link'],
        'konten' => 'Klik link berikut untuk login ke Aplikasi Siswa: {magic_link}',
    ],
    'komponen.footer' => [
        'nama' => 'Footer Sistem Otomatis',
        'kategori' => 'komponen',
        'tipe' => 'komponen',
        'deskripsi' => 'Catatan kaki sistem otomatis di bagian paling bawah pesan melalui tag {@footer}.',
        'variabel_tersedia' => [],
        'konten' => "...\n_Pesan ini dikirim otomatis oleh sistem, mohon tidak membalas pesan ke nomor ini_",
    ],

    /*
    |--------------------------------------------------------------------------
    | Template Pesan Utama (Dipakai langsung oleh modul-modul aplikasi)
    |--------------------------------------------------------------------------
    */
    'tagihan.bayar' => [
        'nama' => 'Pembayaran Tagihan Satuan',
        'kategori' => 'tagihan',
        'tipe' => 'pesan',
        'deskripsi' => 'Dikirim otomatis saat admin mencatat pelunasan/pembayaran satu tagihan siswa.',
        'variabel_tersedia' => ['siswa.nama', 'tagihan.keterangan', 'tagihan.jumlah', 'lembaga', 'magic_link'],
        'konten' => "{@header}\n\nTelah kami terima & *LUNAS* pembayaran atas tagihan *{tagihan.keterangan}* sejumlah *{tagihan.jumlah}*.\n\n{@penutup_bayar}\n\n{@magic_link}\n\n{@footer}",
    ],
    'tagihan.bayar_banyak' => [
        'nama' => 'Pembayaran Banyak Tagihan',
        'kategori' => 'tagihan',
        'tipe' => 'pesan',
        'deskripsi' => 'Dikirim otomatis saat admin melunasi beberapa tagihan sekaligus dari halaman detail siswa.',
        'variabel_tersedia' => ['siswa.nama', 'tagihan.rincian', 'tagihan.total', 'lembaga', 'magic_link'],
        'konten' => "{@header}\n\nTelah kami terima & *LUNAS* pembayaran atas tagihan:\n{tagihan.rincian}dengan total *{tagihan.total}*.\n\n{@penutup_bayar}\n\n{@magic_link}\n\n{@footer}",
    ],
    'tagihan.daftar' => [
        'nama' => 'Rekap Tagihan Siswa Aktif',
        'kategori' => 'tagihan',
        'tipe' => 'pesan',
        'deskripsi' => 'Dikirim dari menu Rekap Tagihan maupun kirim massal tagihan pada Daftar Siswa.',
        'variabel_tersedia' => ['siswa.nama', 'tagihan.rincian', 'tagihan.total', 'tabungan.rincian', 'tabungan.total', 'lembaga', 'kontak.nama', 'magic_link'],
        'konten' => "{@header}\n\n🏫 Berikut informasi resmi terkait tanggungan ananda.\n\n{tagihan.rincian}Dengan total tagihan *{tagihan.total}*.\n\n{@tabungan_daftar}\n\n{@penutup_daftar}\n\n{@magic_link}\n\n{@footer}",
    ],
    'tagihan.daftar_alumni' => [
        'nama' => 'Rekap Tagihan Alumni',
        'kategori' => 'tagihan',
        'tipe' => 'pesan',
        'deskripsi' => 'Dikirim untuk siswa berstatus Alumni (status = 3) yang masih memiliki tanggungan pembayaran.',
        'variabel_tersedia' => ['siswa.nama', 'tagihan.rincian', 'tagihan.total', 'lembaga', 'kontak.nama', 'magic_link'],
        'konten' => "{@header_alumni}\n\nBerikut informasi tanggungan ananda.\n{tagihan.rincian}Total tagihan *{tagihan.total}*.\n\n{@penutup_alumni}\n\n{@magic_link}\n\n{@footer}",
    ],
    'tagihan.info' => [
        'nama' => 'Info Tagihan Tunggal (Manual WA)',
        'kategori' => 'tagihan',
        'tipe' => 'pesan',
        'deskripsi' => 'Digunakan pada tombol kirim WhatsApp langsung di halaman Daftar Tagihan.',
        'variabel_tersedia' => ['siswa.nama', 'tagihan.keterangan', 'tagihan.jumlah', 'tagihan.status', 'lembaga', 'magic_link'],
        'konten' => "{@header}\n\n🏫 Berikut informasi tagihan ananda:\n• Tagihan: *{tagihan.keterangan}*\n• Nominal: *{tagihan.jumlah}*\n• Status: *{tagihan.status}*\n\n{@penutup_umum}\n\n{@magic_link}\n\n{@footer}",
    ],
    'tabungan.potongan' => [
        'nama' => 'Potongan Administrasi Tabungan',
        'kategori' => 'tabungan',
        'tipe' => 'pesan',
        'deskripsi' => 'Dikirim otomatis saat proses pemotongan biaya administrasi tahunan tabungan siswa.',
        'variabel_tersedia' => ['siswa.nama', 'tabungan.potongan', 'tabungan.rincian', 'tabungan.total', 'lembaga', 'kontak.nama', 'tahun', 'magic_link'],
        'konten' => "{@header}\n\n💳 Telah dilakukan pemotongan biaya administrasi tabungan tahun {tahun} sebesar *{tabungan.potongan}*.\n\n🏫 Berikut rincian saldo tabungan ananda saat ini:\n{tabungan.rincian}Dengan Saldo total *{tabungan.total}*.\n\n{@penutup_daftar}\n\n{@magic_link}\n\n{@footer}",
    ],
    'link.resend' => [
        'nama' => 'Kirim Ulang Magic Link Siswa',
        'kategori' => 'autentikasi',
        'tipe' => 'pesan',
        'deskripsi' => 'Dikirim saat admin menekan aksi kirim ulang link login siswa pada halaman Daftar Siswa.',
        'variabel_tersedia' => ['siswa.nama', 'siswa.nis', 'lembaga', 'magic_link'],
        'konten' => "🔑 *Link Login Aplikasi Siswa*\n\nLink login portal siswa untuk ananda *{siswa.nama}* telah diperbarui.\n{@magic_link}\n\n{@footer}",
    ],
];

return [
    'WHATSAPP_NOTIFICATION' => env('WHATSAPP_NOTIFICATION', false),
    'WHATSAPP_TEST_NUMBER' => env('WHATSAPP_TEST_NUMBER', '6281234567890'),
    'WA_API_URL' => env('WA_API_URL', 'https://api.whatsapp.com'),
    'WA_API_TOKEN' => env('WA_API_TOKEN', 'your_api_token_here'),
    'WA_API_TOKEN_12' => env('WA_API_TOKEN_12', 'your_api_token_here'),
    'WA_API_TOKEN_34' => env('WA_API_TOKEN_34', 'your_api_token_here'),
    'WA_API_TOKEN_56' => env('WA_API_TOKEN_56', 'your_api_token_here'),
    'template_defaults' => $defaultTemplates,

    // Legacy key alias untuk kompatibilitas mundur
    'template' => [
        'awal' => $defaultTemplates['komponen.header']['konten'],
        'akhir' => $defaultTemplates['komponen.penutup_umum']['konten'],
        'akhir_bayar' => $defaultTemplates['komponen.penutup_bayar']['konten'],
        'akhir_daftar' => $defaultTemplates['komponen.penutup_daftar']['konten'],
        'awal_alumni' => $defaultTemplates['komponen.header_alumni']['konten'],
        'akhir_alumni' => $defaultTemplates['komponen.penutup_alumni']['konten'],
        'tagihan' => [
            'bayar' => 'Telah kami terima & *LUNAS* pembayaran atas tagihan *{tagihan.keterangan}* sejumlah *{tagihan.jumlah}*.',
            'bayar_banyak' => 'Telah kami terima & *LUNAS* pembayaran atas tagihan {tagihan.rincian} dengan total *{tagihan.total}*.',
            'daftar' => "🏫 Berikut informasi resmi terkait tanggungan ananda.\n\n{tagihan.rincian}Dengan total tagihan *{tagihan.total}*.",
            'daftar_alumni' => "Berikut informasi tanggungan ananda.\n{tagihan.rincian}Total tagihan *{tagihan.total}*.",
            'info' => $defaultTemplates['tagihan.info']['konten'],
        ],
        'tabungan' => [
            'daftar' => $defaultTemplates['komponen.tabungan_daftar']['konten'],
            'potongan' => $defaultTemplates['tabungan.potongan']['konten'],
        ],
        'footer' => $defaultTemplates['komponen.footer']['konten'],
    ],
];
