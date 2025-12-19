<?php

namespace app\controllers;

use Yii;
use app\controllers\BaseRestController;
use app\models\User;
use app\models\Profile;
use app\models\Role;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\UnprocessableEntityHttpException;
use yii\web\NotFoundHttpException;
use app\components\JwtAuth;
use app\models\AuthToken;

class AuthController extends BaseRestController
{
    public $modelClass = User::class;

    public function behaviors()
    {
        $behaviors = parent::behaviors();
        
        // Только logout требует авторизации
        $behaviors['authenticator'] = [
            'class' => JwtAuth::class,
            'except' => ['register', 'login', 'refresh', 'password-reset', 'password-reset-confirm', 'options'],
        ];
        
        return $behaviors;
    }

    /**
     * Регистрация пользователя
     * POST /api/auth/register
     */
    public function actionRegister()
    {
        $rawBody = Yii::$app->request->getRawBody();
        $data = json_decode($rawBody, true);
        
        // Если не удалось распарсить JSON, пробуем getBodyParams
        if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
            $data = Yii::$app->request->getBodyParams();
        }
        
        // Валидация по ТЗ
        $errors = [];
        
        // first_name, last_name - обязательные, только буквы и пробел/дефис, 2-50 символов
        if (!isset($data['first_name']) || trim($data['first_name']) === '' || !preg_match('/^[а-яА-ЯёЁa-zA-Z\s-]{2,50}$/u', trim($data['first_name']))) {
            $errors['first_name'] = ['Имя должно содержать только буквы, пробелы и дефисы, 2-50 символов'];
        }
        
        if (!isset($data['last_name']) || trim($data['last_name']) === '' || !preg_match('/^[а-яА-ЯёЁa-zA-Z\s-]{2,50}$/u', trim($data['last_name']))) {
            $errors['last_name'] = ['Фамилия должна содержать только буквы, пробелы и дефисы, 2-50 символов'];
        }
        
        // email - обязательное и уникальное, формат email
        if (!isset($data['email']) || trim($data['email']) === '' || !filter_var(trim($data['email']), FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = ['Некорректный email'];
        } elseif (User::find()->where(['email' => trim($data['email'])])->exists()) {
            throw new ConflictHttpException('Email уже зарегистрирован');
        }
        
        // phone - обязательное, формат +7XXXXXXXXXX или 8XXXXXXXXXX
        if (!isset($data['phone']) || trim($data['phone']) === '' || !preg_match('/^(\+7|8)\d{10}$/', trim($data['phone']))) {
            $errors['phone'] = ['Телефон должен быть в формате +7XXXXXXXXXX или 8XXXXXXXXXX'];
        } elseif (User::find()->where(['phone' => trim($data['phone'])])->exists()) {
            throw new ConflictHttpException('Телефон уже зарегистрирован');
        }
        
        // password - минимум 8 символов, 1 заглавная, 1 цифра, 1 спецсимвол
        if (!isset($data['password']) || $data['password'] === '' || !preg_match('/^(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/', $data['password'])) {
            $errors['password'] = ['Пароль должен содержать минимум 8 символов, 1 заглавную букву, 1 цифру и 1 спецсимвол'];
        }
        
        // region - обязательное, ISO-код страны (2 символа)
        if (!isset($data['region']) || trim($data['region']) === '' || !preg_match('/^[A-Z]{2}$/', trim($data['region']))) {
            $errors['region'] = ['Регион должен быть ISO-кодом страны (2 символа)'];
        }
        
        // agree_terms - обязательное, должно быть true
        if (!isset($data['agree_terms']) || $data['agree_terms'] !== true && $data['agree_terms'] !== 'true' && $data['agree_terms'] !== 1) {
            $errors['agree_terms'] = ['Необходимо согласие с условиями'];
        }
        
        if (!empty($errors)) {
            Yii::$app->response->statusCode = 422;
            return [
                'error' => [
                    'code' => 422,
                    'message' => 'Ошибка валидации',
                    'errors' => $errors,
                ]
            ];
        }
        
        // Создание пользователя
        $user = new User();
        $user->first_name = trim($data['first_name']);
        $user->last_name = trim($data['last_name']);
        $user->email = trim($data['email']);
        $user->phone = trim($data['phone']);
        $user->setPassword($data['password']);
        $user->region = trim($data['region']);
        $user->role_id = Role::find()->where(['name' => 'user'])->one()->id ?? 3;
        $user->status = User::STATUS_ACTIVE;
        $user->agree_terms_at = date('Y-m-d H:i:s');
        
        if (!$user->save()) {
            throw new UnprocessableEntityHttpException('Ошибка при создании пользователя');
        }
        
        // Создание профиля
        $profile = new Profile();
        $profile->user_id = $user->id;
        $profile->save();
        
        Yii::$app->response->statusCode = 204;
        return null;
    }

    /**
     * Авторизация
     * POST /api/auth/login
     */
    public function actionLogin()
    {
        $data = Yii::$app->request->getBodyParams();
        
        // Валидация
        if (empty($data['email']) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            Yii::$app->response->statusCode = 422;
            return [
                'error' => [
                    'code' => 422,
                    'message' => 'Ошибка валидации',
                    'errors' => ['email' => ['Некорректный email']],
                ]
            ];
        }
        
        if (empty($data['password']) || strlen($data['password']) < 8) {
            Yii::$app->response->statusCode = 422;
            return [
                'error' => [
                    'code' => 422,
                    'message' => 'Ошибка валидации',
                    'errors' => ['password' => ['Пароль должен содержать минимум 8 символов']],
                ]
            ];
        }
        
        $user = User::find()->where(['email' => $data['email']])->one();
        
        if (!$user || !$user->validatePassword($data['password'])) {
            throw new \yii\web\UnauthorizedHttpException('Неверные учётные данные');
        }
        
        if ($user->isBlocked()) {
            Yii::$app->response->statusCode = 423;
            return [
                'error' => [
                    'code' => 423,
                    'message' => 'Учётная запись заблокирована',
                ]
            ];
        }
        
        $user->last_login_at = date('Y-m-d H:i:s');
        $user->save(false);
        
        // Генерация токенов
        $tokens = $this->generateTokens($user);
        
        return $this->formatSuccessResponse($tokens);
    }

    /**
     * Обновление токена
     * POST /api/auth/refresh
     */
    public function actionRefresh()
    {
        $data = Yii::$app->request->getBodyParams();
        
        if (empty($data['refresh_token'])) {
            throw new BadRequestHttpException('Refresh token обязателен');
        }
        
        // Ищем refresh token в БД
        $authToken = AuthToken::find()
            ->where(['token' => $data['refresh_token']])
            ->andWhere(['>', 'expires_at', new \yii\db\Expression('NOW()')])
            ->andWhere(['revoked_at' => null])
            ->one();
        
        if (!$authToken) {
            throw new \yii\web\UnauthorizedHttpException('Неверный refresh token');
        }
        
        $user = $authToken->user;
        
        // Отзываем старый токен
        $authToken->revoke();
        
        // Генерируем новые токены
        $tokens = $this->generateTokens($user);
        
        return $this->formatSuccessResponse($tokens);
    }

    /**
     * Выход
     * POST /api/auth/logout
     */
    public function actionLogout()
    {
        $user = Yii::$app->user->identity;
        $token = Yii::$app->request->getHeaders()->get('Authorization');
        
        if ($token && preg_match('/^Bearer\s+(.*?)$/', $token, $matches)) {
            $authToken = AuthToken::find()
                ->where(['token' => $matches[1], 'user_id' => $user->id])
                ->one();
            
            if ($authToken) {
                $authToken->revoke();
            }
        }
        
        Yii::$app->response->statusCode = 204;
        return null;
    }

    /**
     * Генерация токенов (простая реализация без JWT)
     */
    protected function generateTokens($user)
    {
        $params = Yii::$app->params;
        $security = Yii::$app->security;
        $db = Yii::$app->db;
        
        // Генерируем access token
        $accessToken = $security->generateRandomString(64);
        // Используем MySQL функции для работы с датами
        $accessExpires = $db->createCommand("SELECT DATE_ADD(NOW(), INTERVAL :seconds SECOND) as expires")
            ->bindValue(':seconds', $params['jwt']['accessTokenExpire'])
            ->queryScalar();
        
        // Генерируем refresh token
        $refreshToken = $security->generateRandomString(64);
        $refreshExpires = $db->createCommand("SELECT DATE_ADD(NOW(), INTERVAL :seconds SECOND) as expires")
            ->bindValue(':seconds', $params['jwt']['refreshTokenExpire'])
            ->queryScalar();
        
        // Сохраняем токены в БД
        $ip = Yii::$app->request->getUserIP();
        $ipBinary = $ip ? (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? inet_pton($ip) : inet_pton($ip)) : null;
        
        $accessTokenModel = new AuthToken();
        $accessTokenModel->user_id = $user->id;
        $accessTokenModel->token = $accessToken;
        $accessTokenModel->expires_at = $accessExpires;
        $accessTokenModel->user_agent = Yii::$app->request->getUserAgent();
        $accessTokenModel->ip_address = $ipBinary;
        $accessTokenModel->save();
        
        $refreshTokenModel = new AuthToken();
        $refreshTokenModel->user_id = $user->id;
        $refreshTokenModel->token = $refreshToken;
        $refreshTokenModel->expires_at = $refreshExpires;
        $refreshTokenModel->user_agent = Yii::$app->request->getUserAgent();
        $refreshTokenModel->ip_address = $ipBinary;
        $refreshTokenModel->save();
        
        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_type' => 'Bearer',
            'expires_in' => $params['jwt']['accessTokenExpire'],
        ];
    }

    /**
     * POST /api/auth/password-reset
     * Запрос на сброс пароля
     */
    public function actionPasswordReset()
    {
        $data = Yii::$app->request->getBodyParams();
        
        if (empty($data['email'])) {
            throw new BadRequestHttpException('Email обязателен');
        }

        // Валидация email
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            return $this->formatErrorResponse(422, 'Ошибка валидации', [
                'email' => ['Некорректный email'],
            ]);
        }

        $user = User::findOne(['email' => $data['email']]);
        if (!$user) {
            // Не раскрываем, существует ли пользователь
            return $this->formatSuccessResponse([
                'message' => 'Если пользователь с таким email существует, на него отправлена инструкция по сбросу пароля',
            ]);
        }

        // Генерируем токен сброса пароля
        $security = Yii::$app->security;
        $resetToken = $security->generateRandomString(64);
        // Используем MySQL функции для работы с датами
        $db = Yii::$app->db;
        $expiresAt = $db->createCommand("SELECT DATE_ADD(NOW(), INTERVAL 3600 SECOND) as expires")
            ->queryScalar();

        // Сохраняем токен в БД
        $authToken = new AuthToken();
        $authToken->user_id = $user->id;
        $authToken->token = $resetToken;
        $authToken->expires_at = $expiresAt;
        $authToken->save();

        // В реальном проекте здесь отправка email с токеном
        // Для курсовой токен не возвращается в ответе
        return $this->formatSuccessResponse([
            'message' => 'Если пользователь с таким email существует, на него отправлена инструкция по сбросу пароля',
        ]);
    }

    /**
     * POST /api/auth/password-reset/confirm
     * Подтверждение сброса пароля
     */
    public function actionPasswordResetConfirm()
    {
        $data = Yii::$app->request->getBodyParams();
        
        if (empty($data['token']) || empty($data['password'])) {
            throw new BadRequestHttpException('Токен и новый пароль обязательны');
        }

        // Ищем токен
        $authToken = AuthToken::find()
            ->where(['token' => $data['token']])
            ->andWhere(['>', 'expires_at', new \yii\db\Expression('NOW()')])
            ->andWhere(['IS', 'revoked_at', null])
            ->one();

        if (!$authToken) {
            throw new \yii\web\UnauthorizedHttpException('Неверный или истекший токен');
        }

        $user = $authToken->user;
        if (!$user) {
            throw new NotFoundHttpException('Пользователь не найден');
        }

        // Валидация пароля
        if (strlen($data['password']) < 8) {
            return $this->formatErrorResponse(422, 'Ошибка валидации', [
                'password' => ['Пароль должен содержать минимум 8 символов, 1 заглавную букву, 1 цифру и 1 спецсимвол'],
            ]);
        }

        if (!preg_match('/^(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*(),.?":{}|<>])/', $data['password'])) {
            return $this->formatErrorResponse(422, 'Ошибка валидации', [
                'password' => ['Пароль должен содержать минимум 8 символов, 1 заглавную букву, 1 цифру и 1 спецсимвол'],
            ]);
        }

        // Обновляем пароль
        $user->setPassword($data['password']);
        if (!$user->save()) {
            throw new \Exception('Ошибка обновления пароля');
        }

        // Отзываем токен сброса
        $authToken->revoke();

        return $this->formatSuccessResponse([
            'message' => 'Пароль успешно изменен',
        ]);
    }
}

