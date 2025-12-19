<?php

namespace app\controllers;

use Yii;
use app\controllers\BaseRestController;
use app\models\PromoCode;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\data\ActiveDataProvider;

class PromoCodesController extends BaseRestController
{
    public $modelClass = PromoCode::class;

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
        unset($actions['index'], $actions['create'], $actions['update'], $actions['delete']);
        return $actions;
    }

    public function actionIndex()
    {
        $user = Yii::$app->user->identity;
        if (!$user || !$user->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }
        
        $dataProvider = new ActiveDataProvider([
            'query' => PromoCode::find()->orderBy('created_at DESC'),
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);

        $promos = [];
        foreach ($dataProvider->getModels() as $promo) {
            $promos[] = [
                'id' => $promo->id,
                'code' => $promo->code,
                'discount_type' => $promo->discount_type,
                'discount_value' => (float)$promo->discount_value,
                'max_uses' => $promo->max_uses,
                'times_used' => $promo->times_used,
                'min_order_amount' => $promo->min_order_amount ? (float)$promo->min_order_amount : null,
                'is_active' => (bool)$promo->is_active,
                'starts_at' => $promo->starts_at,
                'ends_at' => $promo->ends_at,
                'created_at' => $promo->created_at,
            ];
        }

        return $this->formatSuccessResponse([
            'promo_codes' => $promos,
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
        if (!$user || !$user->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $data = Yii::$app->request->getBodyParams();
        $promo = new PromoCode();
        $promo->code = $data['code'] ?? null;
        $promo->discount_type = $data['discount_type'] ?? null;
        $promo->discount_value = $data['discount_value'] ?? null;
        $promo->max_uses = isset($data['max_uses']) ? (int)$data['max_uses'] : null;
        $promo->min_order_amount = isset($data['min_order_amount']) ? (float)$data['min_order_amount'] : null;
        $promo->is_active = isset($data['is_active']) ? (bool)$data['is_active'] : true;
        $promo->starts_at = $data['starts_at'] ?? null;
        $promo->ends_at = $data['ends_at'] ?? null;

        if (!$promo->validate()) {
            return $this->formatErrorResponse(422, 'Ошибка валидации', $promo->errors);
        }

        if (!$promo->save()) {
            throw new \Exception('Ошибка создания промокода');
        }

        Yii::$app->response->statusCode = 201;
        return $this->formatSuccessResponse([
            'id' => $promo->id,
            'code' => $promo->code,
            'discount_type' => $promo->discount_type,
            'discount_value' => $promo->discount_value,
            'is_active' => (bool)$promo->is_active,
            'starts_at' => $promo->starts_at,
            'ends_at' => $promo->ends_at,
            'max_uses' => $promo->max_uses,
            'times_used' => $promo->times_used,
            'min_order_amount' => $promo->min_order_amount,
            'created_at' => $promo->created_at,
        ]);
    }

    public function actionUpdate($id)
    {
        $user = Yii::$app->user->identity;
        if (!$user || !$user->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $promo = PromoCode::findOne($id);
        if (!$promo) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        $data = Yii::$app->request->getBodyParams();
        if (isset($data['code'])) {
            $promo->code = $data['code'];
        }
        if (isset($data['discount_type'])) {
            $promo->discount_type = $data['discount_type'];
        }
        if (isset($data['discount_value'])) {
            $promo->discount_value = $data['discount_value'];
        }
        if (isset($data['max_uses'])) {
            $promo->max_uses = $data['max_uses'] !== null ? (int)$data['max_uses'] : null;
        }
        if (isset($data['min_order_amount'])) {
            $promo->min_order_amount = $data['min_order_amount'] !== null ? (float)$data['min_order_amount'] : null;
        }
        if (isset($data['is_active'])) {
            $promo->is_active = (bool)$data['is_active'];
        }
        if (isset($data['starts_at'])) {
            $promo->starts_at = $data['starts_at'];
        }
        if (isset($data['ends_at'])) {
            $promo->ends_at = $data['ends_at'];
        }

        if (!$promo->validate()) {
            return $this->formatErrorResponse(422, 'Ошибка валидации', $promo->errors);
        }

        if (!$promo->save()) {
            throw new \Exception('Ошибка обновления промокода');
        }

        return $this->formatSuccessResponse([
            'id' => $promo->id,
            'code' => $promo->code,
            'discount_type' => $promo->discount_type,
            'discount_value' => $promo->discount_value,
            'is_active' => (bool)$promo->is_active,
            'starts_at' => $promo->starts_at,
            'ends_at' => $promo->ends_at,
            'max_uses' => $promo->max_uses,
            'times_used' => $promo->times_used,
            'min_order_amount' => $promo->min_order_amount,
        ]);
    }

    public function actionDelete($id)
    {
        $user = Yii::$app->user->identity;
        if (!$user || !$user->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $promo = PromoCode::findOne($id);
        if (!$promo) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        if (!$promo->delete()) {
            throw new \Exception('Ошибка удаления промокода');
        }

        Yii::$app->response->statusCode = 204;
        return null;
    }
}

