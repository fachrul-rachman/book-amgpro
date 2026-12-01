<?php

// Indonesian validation messages. Add a rule's message here when a form first uses the rule.
return [
    'required' => ':attribute wajib diisi.',
    'string' => ':attribute harus berupa teks.',
    'array' => ':attribute tidak valid.',
    'integer' => ':attribute harus berupa angka bulat.',
    'regex' => 'Format :attribute tidak valid.',
    'date_format' => 'Format :attribute tidak valid.',
    'enum' => ':attribute tidak valid.',
    'file' => ':attribute harus berupa file.',
    'uploaded' => ':attribute gagal diunggah.',
    'mimes' => ':attribute harus berupa file bertipe: :values.',
    'max' => [
        'string' => ':attribute maksimal :max karakter.',
        'file' => ':attribute maksimal :max KB.',
        'numeric' => ':attribute maksimal :max.',
    ],
    'min' => [
        'string' => ':attribute minimal :min karakter.',
        'numeric' => ':attribute minimal :min.',
    ],
    'confirmed' => 'Konfirmasi :attribute tidak sama.',
    'unique' => ':attribute sudah digunakan.',
    'email' => ':attribute harus berupa alamat email yang valid.',
    'password' => [
        'letters' => ':attribute harus mengandung huruf.',
        'mixed' => ':attribute harus mengandung huruf besar dan huruf kecil.',
        'numbers' => ':attribute harus mengandung angka.',
        'symbols' => ':attribute harus mengandung simbol.',
    ],
    'attributes' => [
        'phone' => 'Nomor telepon',
        'password' => 'Kata sandi',
        'name' => 'Nama lengkap',
        'email' => 'Email',
    ],
];
