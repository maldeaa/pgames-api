<?php

$params = require __DIR__ . '/params.php';
$db = require __DIR__ . '/db.php';

$config = [
    'id' => 'basic',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
    ],
    'components' => [
        'request' => [
            // !!! insert a secret key in the following (if it is empty) - this is required by cookie validation
            'cookieValidationKey' => 'gameshop-c00l-secret-key',
            'parsers' => [
                'application/json' => 'yii\web\JsonParser',
                // multipart/form-data для POST обрабатывается PHP автоматически, парсер нужен только для PATCH/PUT
                'multipart/form-data' => 'yii\web\MultipartFormDataParser',
            ],
        ],
        'cache' => [
            'class' => 'yii\caching\FileCache',
        ],
        'user' => [
            'identityClass' => 'app\models\User',
            'enableAutoLogin' => false,
            'enableSession' => false,
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
            'class' => 'app\components\RestErrorHandler',
        ],
        'mailer' => [
            'class' => \yii\symfonymailer\Mailer::class,
            'viewPath' => '@app/mail',
            // send all mails to a file by default.
            'useFileTransport' => true,
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'db' => $db,
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'enableStrictParsing' => true,
            'rules' => [
                // Главная страница
                '' => 'site/index',
                
                // Auth endpoints
                'POST api/auth/register' => 'auth/register',
                'POST api/auth/login' => 'auth/login',
                'POST api/auth/refresh' => 'auth/refresh',
                'POST api/auth/logout' => 'auth/logout',
                
                // Games
                'GET api/games' => 'games/index',
                'GET api/games/<id:\d+>' => 'games/view',
                'POST api/games' => 'games/create',
                'PATCH api/games/<id:\d+>' => 'games/update',
                'DELETE api/games/<id:\d+>' => 'games/delete',
                
                // Cart
                'GET api/cart' => 'cart/index',
                'POST api/cart/items' => 'cart/add-item',
                'DELETE api/cart/items/<id:\d+>' => 'cart/remove-item',
                
                // Orders
                'GET api/orders' => 'orders/index',
                'GET api/orders/pending' => 'orders/pending',
                'GET api/orders/<id:[\w-]+>' => 'orders/view',
                'POST api/orders' => 'orders/create',
                'POST api/orders/<id:[\w-]+>/pay' => 'orders/pay',
                'POST api/orders/<id:[\w-]+>/deliver' => 'orders/deliver',
                
                // Reviews
                'GET api/games/<gameId:\d+>/reviews' => 'reviews/index',
                'GET api/reviews/pending' => 'reviews/pending',
                'POST api/games/<gameId:\d+>/reviews' => 'reviews/create',
                'DELETE api/reviews/<id:\d+>' => 'reviews/delete',
                'PATCH api/reviews/<id:\d+>/moderate' => 'reviews/moderate',
                
                // Profile
                'GET api/profile' => 'profile/view',
                'PATCH api/profile' => 'profile/update',
                'POST api/profile/avatar' => 'profile/upload-avatar',
                
                // Users (Admin/Moderator)
                'GET api/users' => 'users/index',
                'PATCH api/users/<id:\d+>' => 'users/update',
                'PATCH api/users/<id:\d+>/block' => 'users/block',
                'DELETE api/users/<id:\d+>/avatar' => 'users/delete-avatar',
                
                // Genres
                'GET api/genres' => 'genres/index',
                'POST api/genres' => 'genres/create',
                'PATCH api/genres/<id:\d+>' => 'genres/update',
                'DELETE api/genres/<id:\d+>' => 'genres/delete',
                
                // Preorders
                'GET api/preorders' => 'preorders/index',
                'POST api/preorders' => 'preorders/create',
                'POST api/preorders/<id:\d+>/activate' => 'preorders/activate',
                
                // Password reset
                'POST api/auth/password-reset' => 'auth/password-reset',
                'POST api/auth/password-reset/confirm' => 'auth/password-reset-confirm',
                
                // Promo codes
                'GET api/promo-codes' => 'promo-codes/index',
                'POST api/promo-codes' => 'promo-codes/create',
                'PATCH api/promo-codes/<id:\d+>' => 'promo-codes/update',
                'DELETE api/promo-codes/<id:\d+>' => 'promo-codes/delete',
            ],
        ],
        'response' => [
            'format' => \yii\web\Response::FORMAT_JSON,
            'charset' => 'UTF-8',
        ],
    ],
    'params' => $params,
];

if (YII_ENV_DEV) {
    // configuration adjustments for 'dev' environment
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => 'yii\debug\Module',
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
    ];

    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => 'yii\gii\Module',
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
    ];
}

return $config;
