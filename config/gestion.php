<?php

return [
    // Adresse du site Angular : c'est elle que le QR code de la carte ouvre.
    'front_url' => rtrim(env('FRONT_URL', 'http://localhost:4200'), '/'),

    // Premier compte administrateur, créé une seule fois dans une base vide
    'admin' => [
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    // Programme qui lit le texte des bordereaux (OCR)
    'tesseract' => env('TESSERACT_PATH', PHP_OS_FAMILY === 'Windows'
        ? 'C:\Program Files\Tesseract-OCR\tesseract.exe'
        : 'tesseract'),
];
