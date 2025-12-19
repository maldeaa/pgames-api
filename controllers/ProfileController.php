<?php

namespace app\controllers;

use Yii;
use app\controllers\BaseRestController;
use app\models\Profile;
use yii\web\UploadedFile;
use yii\web\ForbiddenHttpException;

class ProfileController extends BaseRestController
{
    public $modelClass = Profile::class;

    public function actions()
    {
        return [];
    }

    public function behaviors()
    {
        $behaviors = parent::behaviors();
        $behaviors['authenticator'] = [
            'class' => \app\components\JwtAuth::class,
            'except' => ['options'],
        ];
        return $behaviors;
    }

    public function actionView()
    {
        $user = Yii::$app->user->identity;
        $profile = $user->profile;

        if (!$profile) {
            $profile = new Profile();
            $profile->user_id = $user->id;
            $profile->save();
        }

        return $this->formatSuccessResponse([
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'region' => $user->region,
            'avatar_url' => $profile->avatar_url,
            'timezone' => $profile->timezone,
            'language' => $profile->language,
            'notify_email' => (bool)$profile->notify_email,
            'notify_push' => (bool)$profile->notify_push,
            'notify_promotions' => (bool)$profile->notify_promotions,
        ]);
    }

    public function actionUpdate()
    {
        $user = Yii::$app->user->identity;
        $data = Yii::$app->request->getBodyParams();
        $errors = [];

        if (isset($data['first_name'])) {
            if (preg_match('/^[а-яА-ЯёЁa-zA-Z\s-]{2,50}$/u', trim($data['first_name']))) {
                $user->first_name = trim($data['first_name']);
            } else {
                $errors['first_name'] = ['Имя должно содержать только буквы, пробелы и дефисы, 2-50 символов'];
            }
        }

        if (isset($data['last_name'])) {
            if (preg_match('/^[а-яА-ЯёЁa-zA-Z\s-]{2,50}$/u', trim($data['last_name']))) {
                $user->last_name = trim($data['last_name']);
            } else {
                $errors['last_name'] = ['Фамилия должна содержать только буквы, пробелы и дефисы, 2-50 символов'];
            }
        }

        if (isset($data['email'])) {
            if (filter_var(trim($data['email']), FILTER_VALIDATE_EMAIL)) {
                $existing = \app\models\User::find()
                    ->where(['email' => trim($data['email'])])
                    ->andWhere(['!=', 'id', $user->id])
                    ->exists();
                if ($existing) {
                    $errors['email'] = ['Email уже занят'];
                } else {
                    $user->email = trim($data['email']);
                }
            } else {
                $errors['email'] = ['Некорректный email'];
            }
        }

        if (isset($data['phone'])) {
            if (preg_match('/^(\+7|8)\d{10}$/', trim($data['phone']))) {
                $existing = \app\models\User::find()
                    ->where(['phone' => trim($data['phone'])])
                    ->andWhere(['!=', 'id', $user->id])
                    ->exists();
                if ($existing) {
                    $errors['phone'] = ['Телефон уже занят'];
                } else {
                    $user->phone = trim($data['phone']);
                }
            } else {
                $errors['phone'] = ['Телефон должен быть в формате +7XXXXXXXXXX или 8XXXXXXXXXX'];
            }
        }

        if (isset($data['timezone'])) {
            $user->profile->timezone = $data['timezone'];
        }

        if (isset($data['language'])) {
            if (strlen($data['language']) === 2) {
                $user->profile->language = $data['language'];
            }
        }

        if (isset($data['notify_email'])) {
            $user->profile->notify_email = (bool)$data['notify_email'];
        }

        if (isset($data['notify_push'])) {
            $user->profile->notify_push = (bool)$data['notify_push'];
        }

        if (isset($data['notify_promotions'])) {
            $user->profile->notify_promotions = (bool)$data['notify_promotions'];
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

        $user->save(false);
        $user->profile->save();

        return $this->formatSuccessResponse([
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'timezone' => $user->profile->timezone,
            'language' => $user->profile->language,
            'notify_email' => (bool)$user->profile->notify_email,
            'notify_push' => (bool)$user->profile->notify_push,
            'notify_promotions' => (bool)$user->profile->notify_promotions,
        ]);
    }

    public function actionUploadAvatar()
    {
        $user = Yii::$app->user->identity;
        
        // Получаем файл - пробуем разные способы
        $file = UploadedFile::getInstanceByName('file');
        
        // Если не получилось через getInstanceByName, пробуем через модель
        if (!$file) {
            $model = new \yii\base\DynamicModel(['file']);
            $file = UploadedFile::getInstance($model, 'file');
        }
        
        // Если всё ещё не получилось, проверяем $_FILES напрямую
        if (!$file && isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            // Создаем объект UploadedFile вручную из $_FILES
            $fileInfo = $_FILES['file'];
            $file = new UploadedFile();
            $file->name = $fileInfo['name'];
            $file->tempName = $fileInfo['tmp_name'];
            $file->type = $fileInfo['type'];
            $file->size = $fileInfo['size'];
            $file->error = $fileInfo['error'];
        }

        if (!$file || ($file->error !== null && $file->error !== UPLOAD_ERR_OK)) {
            Yii::$app->response->statusCode = 422;
            return [
                'error' => [
                    'code' => 422,
                    'message' => 'Ошибка валидации',
                    'errors' => ['file' => ['Файл обязателен']],
                ]
            ];
        }

        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
        if (!in_array($file->type, $allowedTypes)) {
            Yii::$app->response->statusCode = 415;
            return [
                'error' => [
                    'code' => 415,
                    'message' => 'Неподдерживаемый тип файла. Разрешены: jpg, jpeg, png, webp',
                ]
            ];
        }

        $maxSize = Yii::$app->params['maxUploadSize'];
        if ($file->size > $maxSize) {
            Yii::$app->response->statusCode = 413;
            return [
                'error' => [
                    'code' => 413,
                    'message' => 'Файл слишком большой. Максимальный размер 5 МБ',
                ]
            ];
        }

        if ($file->size < 1024) {
            Yii::$app->response->statusCode = 422;
            return [
                'error' => [
                    'code' => 422,
                    'message' => 'Ошибка валидации',
                    'errors' => ['file' => ['Файл слишком маленький. Минимальный размер 1 КБ']],
                ]
            ];
        }

        $extension = $file->extension;
        $fileName = uniqid() . '.' . $extension;
        $userPath = Yii::getAlias('@webroot/uploads/avatars/' . $user->id . '/');
        
        if (!is_dir($userPath)) {
            mkdir($userPath, 0755, true);
        }

        $fullPath = $userPath . $fileName;
        if ($file->saveAs($fullPath)) {
            // Удаляем старый аватар, если он не плейсхолдер
            $oldAvatar = $user->profile->avatar_url;
            if ($oldAvatar && strpos($oldAvatar, '/placeholder/') === false) {
                $oldPath = parse_url($oldAvatar, PHP_URL_PATH);
                $oldFullPath = Yii::getAlias('@webroot' . $oldPath);
                if (file_exists($oldFullPath)) {
                    @unlink($oldFullPath);
                }
            }
            
            $url = Yii::$app->urlManager->createAbsoluteUrl('/uploads/avatars/' . $user->id . '/' . $fileName);
            $user->profile->avatar_url = $url;
            $user->profile->save();

            return $this->formatSuccessResponse([
                'url' => $url,
                'size' => $file->size,
                'uploaded_at' => date('Y-m-d\TH:i:s\Z'),
            ]);
        }

        Yii::$app->response->statusCode = 500;
        return [
            'error' => [
                'code' => 500,
                'message' => 'Ошибка загрузки файла',
            ]
        ];
    }
}

