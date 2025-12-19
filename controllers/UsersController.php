<?php

namespace app\controllers;

use Yii;
use app\controllers\BaseRestController;
use app\models\User;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\data\ActiveDataProvider;

class UsersController extends BaseRestController
{
    public $modelClass = User::class;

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

    /**
     * Обновление имени и фамилии пользователя (для админа и модератора)
     * PATCH /api/users/{id}
     */
    public function actionUpdate($id)
    {
        $currentUser = Yii::$app->user->identity;
        
        if (!$currentUser || !$currentUser->isModerator()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $user = User::findOne($id);
        if (!$user) {
            throw new NotFoundHttpException('Пользователь не найден');
        }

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

        if (!$user->save(false)) {
            Yii::$app->response->statusCode = 500;
            return [
                'error' => [
                    'code' => 500,
                    'message' => 'Ошибка обновления пользователя',
                ]
            ];
        }

        return $this->formatSuccessResponse([
            'id' => $user->id,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'updated_at' => $user->updated_at,
        ]);
    }

    /**
     * Удаление аватарки пользователя (для админа и модератора)
     * DELETE /api/users/{id}/avatar
     */
    public function actionDeleteAvatar($id)
    {
        $currentUser = Yii::$app->user->identity;
        
        if (!$currentUser || !$currentUser->isModerator()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $user = User::findOne($id);
        if (!$user) {
            throw new NotFoundHttpException('Пользователь не найден');
        }

        $profile = $user->profile;
        if (!$profile) {
            Yii::$app->response->statusCode = 204;
            return null;
        }

        $avatarUrl = $profile->avatar_url;
        
        // Удаляем файл аватарки, если это не плейсхолдер
        if ($avatarUrl && strpos($avatarUrl, '/placeholder/') === false) {
            $oldPath = parse_url($avatarUrl, PHP_URL_PATH);
            $oldFullPath = Yii::getAlias('@webroot' . $oldPath);
            if (file_exists($oldFullPath)) {
                @unlink($oldFullPath);
            }
        }

        // Устанавливаем дефолтное значение плейсхолдера (поле NOT NULL в БД)
        $profile->avatar_url = 'https://k-chulochy.сделай.site/placeholder/avatar.png';
        $profile->save(false);

        Yii::$app->response->statusCode = 204;
        return null;
    }

    /**
     * Получение списка пользователей (для админа и модератора)
     * GET /api/users
     */
    public function actionIndex()
    {
        $currentUser = Yii::$app->user->identity;
        
        if (!$currentUser || !$currentUser->isModerator()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $query = User::find()
            ->with(['role', 'profile'])
            ->where(['IS', 'deleted_at', null])
            ->orderBy(['created_at' => SORT_DESC]);

        $status = Yii::$app->request->get('status');
        if ($status && in_array($status, ['active', 'blocked', 'deleted'])) {
            $query->andWhere(['status' => $status]);
        }

        $q = Yii::$app->request->get('q');
        if ($q) {
            $query->andWhere([
                'or',
                ['like', 'first_name', $q],
                ['like', 'last_name', $q],
                ['like', 'email', $q],
            ]);
        }

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => 20,
                'page' => (int)Yii::$app->request->get('page', 1) - 1,
            ],
        ]);

        $users = [];
        foreach ($dataProvider->getModels() as $user) {
            $profile = $user->profile;
            $users[] = [
                'id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'region' => $user->region,
                'status' => $user->status,
                'role' => $user->role ? $user->role->name : null,
                'avatar_url' => $profile ? $profile->avatar_url : null,
                'created_at' => $user->created_at,
                'last_login_at' => $user->last_login_at,
            ];
        }

        return $this->formatSuccessResponse([
            'users' => $users,
            'pagination' => [
                'page' => $dataProvider->pagination->page + 1,
                'per_page' => $dataProvider->pagination->pageSize,
                'total' => $dataProvider->totalCount,
            ],
        ]);
    }

    /**
     * Блокировка/разблокировка пользователя (для админа и модератора)
     * PATCH /api/users/{id}/block
     */
    public function actionBlock($id)
    {
        $currentUser = Yii::$app->user->identity;
        
        if (!$currentUser || !$currentUser->isModerator()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $user = User::findOne($id);
        if (!$user) {
            throw new NotFoundHttpException('Пользователь не найден');
        }

        if ($currentUser->id === $user->id) {
            throw new ForbiddenHttpException('Нельзя заблокировать самого себя');
        }

        // Проверка прав на блокировку по ролям
        if ($currentUser->isAdmin()) {
            if ($user->isAdmin()) {
                throw new ForbiddenHttpException('Админ не может заблокировать другого админа');
            }
        } else {
            if ($user->isAdmin()) {
                throw new ForbiddenHttpException('Модератор не может заблокировать админа');
            }
            if ($user->isModerator()) {
                throw new ForbiddenHttpException('Модератор не может заблокировать другого модератора');
            }
        }

        $data = Yii::$app->request->getBodyParams();
        
        if (!isset($data['status']) || !in_array($data['status'], [User::STATUS_ACTIVE, User::STATUS_BLOCKED])) {
            Yii::$app->response->statusCode = 422;
            return [
                'error' => [
                    'code' => 422,
                    'message' => 'Ошибка валидации',
                    'errors' => ['status' => ['Статус должен быть "active" или "blocked"']],
                ]
            ];
        }

        $user->status = $data['status'];
        
        if (!$user->save(false)) {
            Yii::$app->response->statusCode = 500;
            return [
                'error' => [
                    'code' => 500,
                    'message' => 'Ошибка обновления статуса пользователя',
                ]
            ];
        }

        return $this->formatSuccessResponse([
            'id' => $user->id,
            'status' => $user->status,
            'updated_at' => $user->updated_at,
        ]);
    }
}

