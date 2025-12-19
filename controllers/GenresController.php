<?php

namespace app\controllers;

use Yii;
use app\controllers\BaseRestController;
use app\models\Genre;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\BadRequestHttpException;
use yii\data\ActiveDataProvider;

class GenresController extends BaseRestController
{
    public $modelClass = Genre::class;

    public function behaviors()
    {
        $behaviors = parent::behaviors();
        
        $behaviors['authenticator'] = [
            'class' => \app\components\JwtAuth::class,
            'except' => ['index', 'options'],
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
        $dataProvider = new ActiveDataProvider([
            'query' => Genre::find()->orderBy('name'),
            'pagination' => false,
        ]);

        return $this->formatSuccessResponse([
            'genres' => $dataProvider->getModels(),
        ]);
    }

    public function actionCreate()
    {
        $user = Yii::$app->user->identity;
        if (!$user || !$user->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $data = Yii::$app->request->getBodyParams();
        $genre = new Genre();
        $genre->name = $data['name'] ?? null;
        $genre->slug = $data['slug'] ?? null;

        if (!$genre->validate()) {
            return $this->formatErrorResponse(422, 'Ошибка валидации', $genre->errors);
        }

        if (!$genre->save()) {
            throw new \Exception('Ошибка создания жанра');
        }

        Yii::$app->response->statusCode = 201;
        return $this->formatSuccessResponse([
            'id' => $genre->id,
            'name' => $genre->name,
            'slug' => $genre->slug,
            'created_at' => $genre->created_at,
        ]);
    }

    public function actionUpdate($id)
    {
        $user = Yii::$app->user->identity;
        if (!$user || !$user->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $genre = Genre::findOne($id);
        if (!$genre) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        $data = Yii::$app->request->getBodyParams();
        if (isset($data['name'])) {
            $genre->name = $data['name'];
        }
        if (isset($data['slug'])) {
            $genre->slug = $data['slug'];
        }

        if (!$genre->validate()) {
            return $this->formatErrorResponse(422, 'Ошибка валидации', $genre->errors);
        }

        if (!$genre->save()) {
            throw new \Exception('Ошибка обновления жанра');
        }

        return $this->formatSuccessResponse([
            'id' => $genre->id,
            'name' => $genre->name,
            'slug' => $genre->slug,
            'created_at' => $genre->created_at,
        ]);
    }

    public function actionDelete($id)
    {
        $user = Yii::$app->user->identity;
        if (!$user || !$user->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $genre = Genre::findOne($id);
        if (!$genre) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        $hasGames = \app\models\GameGenre::find()
            ->where(['genre_id' => $id])
            ->exists();

        if ($hasGames) {
            throw new BadRequestHttpException('Нельзя удалить жанр, к которому привязаны игры');
        }

        if (!$genre->delete()) {
            throw new \Exception('Ошибка удаления жанра');
        }

        Yii::$app->response->statusCode = 204;
        return null;
    }
}

