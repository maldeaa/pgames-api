<?php

namespace app\controllers;

use Yii;
use app\controllers\BaseRestController;
use app\models\Preorder;
use app\models\Game;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\BadRequestHttpException;
use yii\data\ActiveDataProvider;

class PreordersController extends BaseRestController
{
    public $modelClass = Preorder::class;

    public function behaviors()
    {
        $behaviors = parent::behaviors();
        
        $behaviors['authenticator'] = [
            'class' => \app\components\JwtAuth::class,
            'except' => ['options'],
        ];
        
        return $behaviors;
    }

    public function actions()
    {
        $actions = parent::actions();
        unset($actions['index'], $actions['create']);
        return $actions;
    }

    public function actionIndex()
    {
        $user = Yii::$app->user->identity;
        if (!$user) {
            throw new ForbiddenHttpException('Требуется авторизация');
        }

        $query = Preorder::find()
            ->where(['user_id' => $user->id])
            ->orderBy(['created_at' => SORT_DESC]);

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);

        $preorders = [];
        foreach ($dataProvider->getModels() as $preorder) {
            $preorders[] = [
                'id' => $preorder->id,
                'game_id' => $preorder->game_id,
                'game_title' => $preorder->game ? $preorder->game->title : null,
                'status' => $preorder->status,
                'release_date' => $preorder->release_date,
                'bonus_details' => $preorder->bonus_details,
                'created_at' => $preorder->created_at,
            ];
        }

        return $this->formatSuccessResponse([
            'preorders' => $preorders,
            'pagination' => [
                'page' => $dataProvider->pagination->page + 1,
                'per_page' => $dataProvider->pagination->pageSize,
                'total' => $dataProvider->totalCount,
            ],
        ]);
    }

    public function actionCreate()
    {
        $user = Yii::$app->user->identity;
        if (!$user) {
            throw new ForbiddenHttpException('Требуется авторизация');
        }

        // Проверка блокировки
        if ($user->isBlocked()) {
            throw new ForbiddenHttpException('Учётная запись заблокирована');
        }

        $data = Yii::$app->request->getBodyParams();

        if (empty($data['game_id'])) {
            return $this->formatErrorResponse(422, 'Ошибка валидации', [
                'game_id' => ['Поле обязательно'],
            ]);
        }

        $game = Game::findOne($data['game_id']);
        if (!$game) {
            throw new NotFoundHttpException('Игра не найдена');
        }

        $existing = Preorder::find()
            ->where(['user_id' => $user->id, 'game_id' => $data['game_id']])
            ->one();

        if ($existing) {
            throw new BadRequestHttpException('Предзаказ уже существует');
        }

        $preorder = new Preorder();
        $preorder->user_id = $user->id;
        $preorder->game_id = $data['game_id'];
        $preorder->release_date = $data['release_date'] ?? $game->release_date;
        $preorder->bonus_details = $data['bonus_details'] ?? null;
        
        // Определяем статус в зависимости от даты релиза
        $releaseDate = strtotime($preorder->release_date);
        $today = strtotime(date('Y-m-d'));
        if ($releaseDate > $today) {
            $preorder->status = Preorder::STATUS_WAITING;
        } else {
            $preorder->status = Preorder::STATUS_AVAILABLE;
        }

        if (!$preorder->validate()) {
            return $this->formatErrorResponse(422, 'Ошибка валидации', $preorder->errors);
        }

        if (!$preorder->save()) {
            throw new \Exception('Ошибка создания предзаказа');
        }

        Yii::$app->response->statusCode = 201;
        return $this->formatSuccessResponse([
            'id' => $preorder->id,
            'game_id' => $preorder->game_id,
            'status' => $preorder->status,
            'release_date' => $preorder->release_date,
            'bonus_details' => $preorder->bonus_details,
            'created_at' => $preorder->created_at,
        ]);
    }

    public function actionActivate($id)
    {
        $user = Yii::$app->user->identity;
        if (!$user) {
            throw new ForbiddenHttpException('Требуется авторизация');
        }

        // Проверка блокировки
        if ($user->isBlocked()) {
            throw new ForbiddenHttpException('Учётная запись заблокирована');
        }

        $preorder = Preorder::find()
            ->where(['id' => $id, 'user_id' => $user->id])
            ->one();

        if (!$preorder) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        if ($preorder->status !== Preorder::STATUS_AVAILABLE) {
            throw new BadRequestHttpException('Предзаказ недоступен для активации');
        }

        $preorder->status = Preorder::STATUS_DELIVERED;
        if (!$preorder->save()) {
            throw new \Exception('Ошибка активации предзаказа');
        }

        return $this->formatSuccessResponse([
            'id' => $preorder->id,
            'status' => $preorder->status,
            'updated_at' => $preorder->updated_at,
        ]);
    }
}

