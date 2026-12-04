<?php

declare(strict_types=1);

/*
 * Pesan kolom formulir akun (lihat lang/en/validation.php). Ganti baris mana pun di
 * lang/vendor/account/id/validation.php.
 */
return [
    'name' => [
        'required' => 'Masukkan nama Anda.',
    ],
    'email' => [
        'required' => 'Masukkan alamat email Anda.',
        'email' => 'Masukkan alamat email seperti nama@contoh.com.',
    ],
    'phone' => [
        'required' => 'Masukkan nomor telepon Anda.',
    ],
    'password' => [
        'required' => 'Masukkan kata sandi Anda.',
    ],
    'new_password' => [
        'required' => 'Buat kata sandi.',
        'confirmed' => 'Kedua kata sandi tidak sama.',
        'min' => 'Gunakan minimal :min karakter.',
    ],
    'current_password' => [
        'required' => 'Masukkan kata sandi Anda saat ini.',
    ],
    'code' => [
        'required' => 'Masukkan kode dari email.',
    ],
    'terms' => [
        'accepted' => 'Centang kotaknya untuk menyetujui ketentuan.',
    ],
    'confirm' => [
        'accepted' => 'Centang kotaknya untuk mengonfirmasi.',
    ],
];
