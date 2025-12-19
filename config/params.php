<?php

return [
    'adminEmail' => 'admin@example.com',
    'senderEmail' => 'noreply@example.com',
    'senderName' => 'Game Store',
    
    // JWT настройки
    'jwt' => [
        'secret' => 'your-secret-key-change-in-production',
        'accessTokenExpire' => 3600, // 1 час
        'refreshTokenExpire' => 2592000, // 30 дней
    ],
    
    // Настройки загрузки файлов
    'maxUploadSize' => 5 * 1024 * 1024, // 5 МБ
    'allowedImageTypes' => ['image/jpeg', 'image/png', 'image/webp'],
];
