<?php

namespace app\controllers;

use Yii;
use app\controllers\BaseRestController;
use app\models\Review;
use app\models\Game;
use app\models\DigitalKey;
use yii\web\ForbiddenHttpException;
use yii\web\ConflictHttpException;
use yii\web\NotFoundHttpException;

class ReviewsController extends BaseRestController
{
    public $modelClass = Review::class;

    public function actions()
    {
        return [];
    }

    public function behaviors()
    {
        $behaviors = parent::behaviors();
        $behaviors['authenticator'] = [
            'class' => \app\components\JwtAuth::class,
            'except' => ['index', 'options'],
        ];
        return $behaviors;
    }

    public function actionPending()
    {
        $user = Yii::$app->user->identity;
        if (!$user->isModerator()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $reviews = Review::find()
            ->where(['status' => Review::STATUS_PENDING])
            ->orderBy(['created_at' => SORT_DESC])
            ->all();

        $result = [];
        foreach ($reviews as $review) {
            $result[] = [
                'id' => $review->id,
                'game_id' => $review->game_id,
                'game_title' => $review->game->title,
                'user_id' => $review->user_id,
                'user_name' => $review->user->first_name . ' ' . $review->user->last_name,
                'rating' => $review->rating,
                'comment' => $review->comment,
                'hours_played' => $review->hours_played,
                'platform' => $review->platform,
                'spoiler' => (bool)$review->spoiler,
                'tags' => $review->getTagsArray(),
                'created_at' => $review->created_at,
            ];
        }

        return $this->formatSuccessResponse($result);
    }

    public function actionIndex($gameId)
    {
        $game = Game::findOne($gameId);
        if (!$game) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        $reviews = Review::find()
            ->where(['game_id' => $gameId, 'status' => Review::STATUS_PUBLISHED])
            ->orderBy(['created_at' => SORT_DESC])
            ->all();

        $result = [];
        foreach ($reviews as $review) {
            $result[] = [
                'id' => $review->id,
                'user_id' => $review->user_id,
                'rating' => $review->rating,
                'comment' => $review->comment,
                'hours_played' => $review->hours_played,
                'platform' => $review->platform,
                'spoiler' => (bool)$review->spoiler,
                'tags' => $review->getTagsArray(),
                'created_at' => $review->created_at,
            ];
        }

        return $this->formatSuccessResponse($result);
    }

    public function actionCreate($gameId)
    {
        $user = Yii::$app->user->identity;
        
        // Проверка блокировки
        if ($user->isBlocked()) {
            throw new ForbiddenHttpException('Учётная запись заблокирована');
        }
        
        $game = Game::findOne($gameId);
        if (!$game) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        $existing = Review::find()
            ->where(['game_id' => $gameId, 'user_id' => $user->id])
            ->one();

        if ($existing) {
            throw new ConflictHttpException('Отзыв уже существует для данного пользователя и игры');
        }

        if (!$user->isAdmin() && !$user->isModerator()) {
            $hasPurchase = DigitalKey::find()
                ->joinWith('order')
                ->where(['digital_keys.game_id' => $gameId, 'orders.user_id' => $user->id])
                ->andWhere(['IN', 'digital_keys.status', [DigitalKey::STATUS_DELIVERED, DigitalKey::STATUS_ACTIVATED]])
                ->exists();

            if (!$hasPurchase) {
                Yii::$app->response->statusCode = 403;
                return [
                    'error' => [
                        'code' => 403,
                        'message' => 'Доступ запрещён: игра не куплена',
                    ]
                ];
            }
        }

        $data = Yii::$app->request->getBodyParams();
        $errors = [];

        if (empty($data['rating']) || !is_numeric($data['rating']) || $data['rating'] < 1 || $data['rating'] > 10) {
            $errors['rating'] = ['Рейтинг должен быть 1-10'];
        }

        if (empty($data['comment']) || strlen($data['comment']) < 20 || strlen($data['comment']) > 2000) {
            $errors['comment'] = ['Комментарий должен быть 20-2000 символов'];
        }

        if (!isset($data['hours_played']) || !is_numeric($data['hours_played']) || $data['hours_played'] < 0) {
            $errors['hours_played'] = ['Количество часов должно быть >= 0'];
        }

        $allowedCodes = \app\models\Platform::getAllowedCodes();
        $platformCode = $data['platform'] ?? null;
        if (empty($platformCode) || !in_array($platformCode, $allowedCodes)) {
            $errors['platform'] = ['Недопустимая платформа. Допустимые: ' . implode(', ', $allowedCodes)];
        } else {
            // Конвертируем код платформы в title (в БД хранится title)
            $platformMap = \app\models\Platform::getCodeToTitleMap();
            $data['platform'] = $platformMap[$platformCode];
        }

        if (isset($data['tags']) && is_array($data['tags'])) {
            if (count($data['tags']) > 5) {
                $errors['tags'] = ['Максимум 5 тегов'];
            } else {
                foreach ($data['tags'] as $tag) {
                    if (!is_string($tag) || strlen($tag) < 2 || strlen($tag) > 30) {
                        $errors['tags'] = ['Каждый тег должен быть строкой 2-30 символов'];
                        break;
                    }
                }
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

        $review = new Review();
        $review->game_id = $gameId;
        $review->user_id = $user->id;
        $review->rating = (int)$data['rating'];
        $review->comment = $data['comment'];
        $review->hours_played = (int)$data['hours_played'];
        $review->platform = $data['platform'];
        $review->spoiler = isset($data['spoiler']) ? (bool)$data['spoiler'] : false;
        if (isset($data['tags'])) {
            $review->setTagsArray($data['tags']);
        }
        $review->status = Review::STATUS_PENDING;

        if (!$review->save()) {
            Yii::$app->response->statusCode = 422;
            return [
                'error' => [
                    'code' => 422,
                    'message' => 'Ошибка валидации',
                    'errors' => $review->errors,
                ]
            ];
        }

        Yii::$app->response->statusCode = 201;
        return $this->formatSuccessResponse([
            'id' => $review->id,
            'game_id' => $review->game_id,
            'user_id' => $review->user_id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'hours_played' => $review->hours_played,
            'platform' => $review->platform,
            'spoiler' => $review->spoiler,
            'tags' => $review->getTagsArray(),
            'created_at' => $review->created_at,
            'status' => $review->status,
        ], 201);
    }

    public function actionDelete($id)
    {
        $user = Yii::$app->user->identity;
        $review = Review::findOne($id);

        if (!$review) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        if ($review->user_id !== $user->id && !$user->isModerator()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $review->delete();

        Yii::$app->response->statusCode = 204;
        return null;
    }

    public function actionModerate($id)
    {
        $user = Yii::$app->user->identity;
        if (!$user->isModerator()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $review = Review::findOne($id);
        if (!$review) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        if ($review->status !== Review::STATUS_PENDING) {
            throw new ConflictHttpException('Отзыв уже модерирован');
        }

        $data = Yii::$app->request->getBodyParams();
        $errors = [];

        if (!isset($data['action']) || empty($data['action']) || !in_array($data['action'], ['publish', 'reject', 'delete'])) {
            $errors['action'] = ['Действие должно быть publish, reject или delete'];
        }

        if (isset($data['action']) && $data['action'] === 'reject') {
            if (!isset($data['reason']) || empty($data['reason']) || !in_array($data['reason'], ['spam', 'offensive', 'fake', 'other'])) {
                $errors['reason'] = ['Причина отклонения обязательна'];
            }
        }

        if (isset($data['tags']) && is_array($data['tags'])) {
            if (count($data['tags']) > 5) {
                $errors['tags'] = ['Максимум 5 тегов'];
            } else {
                foreach ($data['tags'] as $tag) {
                    if (!is_string($tag) || strlen($tag) < 2 || strlen($tag) > 30) {
                        $errors['tags'] = ['Каждый тег должен быть строкой 2-30 символов'];
                        break;
                    }
                }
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

        if (isset($data['spoiler'])) {
            $review->spoiler = (bool)$data['spoiler'];
        }

        if (isset($data['tags'])) {
            $review->setTagsArray($data['tags']);
        }

        if ($data['action'] === 'publish') {
            $review->status = Review::STATUS_PUBLISHED;
            $review->moderated_by = $user->id;
            $review->moderated_at = date('Y-m-d H:i:s');
            $review->save();
        } elseif ($data['action'] === 'delete') {
            $review->delete();
            Yii::$app->response->statusCode = 204;
            return null;
        } else {
            $review->status = Review::STATUS_REJECTED;
            $review->moderation_reason = $data['reason'];
            $review->moderated_by = $user->id;
            $review->moderated_at = date('Y-m-d H:i:s');
            $review->save();
        }

        return $this->formatSuccessResponse([
            'id' => $review->id,
            'status' => $review->status,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'hours_played' => $review->hours_played,
            'platform' => $review->platform,
            'spoiler' => (bool)$review->spoiler,
            'tags' => $review->getTagsArray(),
            'moderated_by' => $review->moderated_by,
            'moderated_at' => $review->moderated_at,
        ]);
    }
}

