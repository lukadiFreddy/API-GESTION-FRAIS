<?php

return [
    // Adresse du site Angular : c'est elle que le QR code de la carte ouvre.
    'front_url' => rtrim(env('FRONT_URL', 'http://localhost:4200'), '/'),
];
