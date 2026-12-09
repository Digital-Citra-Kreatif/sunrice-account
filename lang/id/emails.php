<?php

declare(strict_types=1);

return [
    'trouble' => 'Jika tombol ":action" tidak berfungsi, salin alamat ini ke browser Anda:',
    // Bingkai setiap email (x-sunrice-mail::layout): tautan di kaki email, tautan berhenti berlangganan email pemasaran.
    'frame' => [
        'website' => 'Situs web',
        'account' => 'Akun saya',
        'unsubscribe' => 'Berhenti berlangganan',
    ],
    'hello' => 'Hai :name,',
    'hello_anonymous' => 'Halo,',
    'welcome' => [
        'subject' => 'Selamat datang di :site',
        'greeting' => 'Selamat datang di :site',
        'intro' => 'Akun Anda di :site sudah siap. Anda bisa masuk kapan saja dengan alamat email ini.',
        'action' => 'Buka akun saya',
    ],
    'staff_registration' => [
        'subject' => 'Pelanggan baru di :site: :name',
        'heading' => 'Akun pelanggan baru',
        'intro' => ':name baru saja membuat akun di :site.',
        'details' => ':name (:email)',
        'name' => 'Nama',
        'email' => 'Email',
        'when' => 'Mendaftar',
        'how' => 'Cara',
        'via' => [
            'form' => 'Formulir pendaftaran',
            'code' => 'Kode masuk',
            'google' => 'Google',
        ],
        'action' => 'Lihat pelanggan',
    ],
    'staff_deletion' => [
        'subject' => 'Permintaan penghapusan akun di :site: :name',
        'heading' => 'Permintaan penghapusan akun',
        'intro' => ':name meminta akunnya di :site dihapus.',
        'details' => ':name (:email). Tangani di admin.',
        'name' => 'Nama',
        'email' => 'Email',
        'when' => 'Diminta',
        'next' => 'Tangani di admin: Hapus menghapus data pribadi akun ini.',
        'action' => 'Buka akun',
    ],
];
