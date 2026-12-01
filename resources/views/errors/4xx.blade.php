@include('errors.layout', [
    'title' => match ($exception->getStatusCode()) {
        403 => 'Akses ditolak',
        404 => 'Halaman tidak ditemukan',
        419 => 'Sesi berakhir',
        429 => 'Terlalu banyak permintaan',
        default => 'Permintaan tidak dapat diproses',
    },
    'message' => match ($exception->getStatusCode()) {
        403 => 'Anda tidak memiliki akses ke halaman ini.',
        404 => 'Periksa kembali alamat yang Anda buka.',
        419 => 'Muat ulang halaman, lalu coba lagi.',
        429 => 'Tunggu sebentar, lalu coba lagi.',
        default => 'Muat ulang halaman, lalu coba lagi.',
    },
])
