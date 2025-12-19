<?php

namespace app\controllers;

use Yii;
use app\controllers\BaseRestController;
use app\models\Game;
use app\models\Genre;
use app\models\MediaFile;
use app\models\Platform;
use app\models\Setting;
use yii\data\ActiveDataProvider;
use yii\web\NotFoundHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\BadRequestHttpException;
use yii\web\UploadedFile;

class GamesController extends BaseRestController
{
    public $modelClass = Game::class;

    public function behaviors()
    {
        $behaviors = parent::behaviors();
        
        $behaviors['authenticator'] = [
            'class' => \app\components\JwtAuth::class,
            'except' => ['index', 'view', 'options'],
        ];
        
        return $behaviors;
    }

    public function actions()
    {
        $actions = parent::actions();
        unset($actions['index'], $actions['view'], $actions['create'], $actions['update'], $actions['delete']);
        return $actions;
    }

    public function actionIndex()
    {
        $query = Game::find()
            ->where(['is_active' => 1])
            ->andWhere(['IS', 'deleted_at', null])
            ->andWhere(['OR', ['IS', 'license_expires_at', null], ['>=', 'license_expires_at', date('Y-m-d')]]);

        $genre = Yii::$app->request->get('genre');
        if ($genre) {
            $genreModel = Genre::find()->where(['slug' => $genre])->one();
            if (!$genreModel) {
                throw new BadRequestHttpException('Недопустимая комбинация фильтров');
            }
            $query->joinWith('genres')->andWhere(['genres.id' => $genreModel->id]);
        }

        $platform = Yii::$app->request->get('platform');
        $platformTitle = null;
        if ($platform) {
            $platformMap = Platform::getCodeToTitleMap();
            if (isset($platformMap[$platform])) {
                // Если найден по code, конвертируем в title
                $platformTitle = $platformMap[$platform];
            } else {
                // Если не найден по code, проверяем по title (для обратной совместимости)
                $allowedTitles = Platform::getAllowedTitles();
                if (!in_array($platform, $allowedTitles)) {
                    throw new BadRequestHttpException('Недопустимая комбинация фильтров');
                }
                $platformTitle = $platform;
            }
        }

        $ageRating = Yii::$app->request->get('age_rating');
        if ($ageRating) {
            // Нормализуем значение: в URL символ + интерпретируется как пробел
            // Заменяем пробел в конце на +, если значение заканчивается на цифру
            $ageRating = trim($ageRating);
            if (preg_match('/^\d+$/', $ageRating)) {
                $ageRating .= '+';
            } elseif (preg_match('/^(\d+)\s+$/', $ageRating, $matches)) {
                $ageRating = $matches[1] . '+';
            }
            
            $allowed = ['0+', '6+', '12+', '16+', '18+'];
            if (!in_array($ageRating, $allowed)) {
                throw new BadRequestHttpException('Недопустимая комбинация фильтров');
            }
            $query->andWhere(['age_rating' => $ageRating]);
        }

        $q = Yii::$app->request->get('q');
        if ($q) {
            $query->andWhere(['LIKE', 'title', $q]);
        }

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => 20,
                'page' => (int)Yii::$app->request->get('page', 1) - 1,
            ],
        ]);

        $games = [];
        foreach ($dataProvider->getModels() as $game) {
            $gamePlatforms = $game->getPlatformsArray();
            
            // Фильтр по платформе в PHP после загрузки (используем title)
            if ($platformTitle && !in_array($platformTitle, $gamePlatforms)) {
                continue;
            }
            
            $games[] = [
                'id' => $game->id,
                'title' => $game->title,
                'slug' => $game->slug,
                'price' => $game->price,
                'cover_url' => $this->getCoverUrl($game),
                'platforms' => $gamePlatforms,
                'genres' => array_map(function($g) { return $g->name; }, $game->genres),
            ];
        }

        return $this->formatSuccessResponse([
            'games' => $games,
            'pagination' => [
                'page' => $dataProvider->pagination->page + 1,
                'per_page' => $dataProvider->pagination->pageSize,
                'total' => $dataProvider->totalCount,
            ],
        ]);
    }

    public function actionView($id)
    {
        $game = Game::find()
            ->where(['id' => $id, 'is_active' => 1])
            ->andWhere(['IS', 'deleted_at', null])
            ->one();

        if (!$game) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        return $this->formatSuccessResponse($this->serializeGame($game));
    }

    public function actionCreate()
    {
        if (!Yii::$app->user->identity || !Yii::$app->user->identity->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $data = Yii::$app->request->post();
        $errors = [];

        if (empty($data['title']) || strlen($data['title']) < 3 || strlen($data['title']) > 200) {
            $errors['title'] = ['Название должно быть 3-200 символов'];
        }

        if (empty($data['slug']) || !preg_match('/^[a-z0-9_-]{3,100}$/', $data['slug'])) {
            $errors['slug'] = ['Slug должен быть 3-100 символов, только латиница, цифры, дефис и подчёркивание'];
        } elseif (Game::find()->where(['slug' => $data['slug']])->exists()) {
            $errors['slug'] = ['Slug уже занят'];
        }

        $allowedPlatforms = Platform::getAllowedCodes();
        if (empty($data['platforms']) || !is_array($data['platforms']) || count($data['platforms']) < 1) {
            $errors['platforms'] = ['Минимум одна платформа. Допустимые: ' . implode(', ', $allowedPlatforms)];
        } else {
            foreach ($data['platforms'] as $p) {
                if (!in_array($p, $allowedPlatforms)) {
                    $errors['platforms'] = ['Недопустимая платформа. Допустимые: ' . implode(', ', $allowedPlatforms)];
                    break;
                }
            }
        }

        if (!isset($data['price']) || !is_numeric($data['price']) || $data['price'] < 0 || $data['price'] > 999999) {
            $errors['price'] = ['Цена должна быть 0-999999'];
        }

        if (empty($data['release_date']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['release_date'])) {
            $errors['release_date'] = ['Дата должна быть в формате YYYY-MM-DD'];
        }

        $allowedRatings = ['0+', '6+', '12+', '16+', '18+'];
        if (empty($data['age_rating']) || !in_array($data['age_rating'], $allowedRatings)) {
            $errors['age_rating'] = ['Недопустимый возрастной рейтинг. Допустимые: ' . implode(', ', $allowedRatings)];
        }

        if (isset($data['description']) && strlen($data['description']) > 5000) {
            $errors['description'] = ['Описание максимум 5000 символов'];
        }

        $validatedGenres = [];
        if (isset($data['genres'])) {
            if (!is_array($data['genres']) || count($data['genres']) < 1) {
                $errors['genres'] = ['Минимум один жанр'];
            } else {
                // Проверяем, что все жанры существуют (принимаем ID или slug)
                foreach ($data['genres'] as $genreInput) {
                    $genre = null;
                    if (is_numeric($genreInput)) {
                        // Если число - ищем по ID
                        $genre = Genre::find()->where(['id' => (int)$genreInput])->one();
                    } else {
                        // Если строка - ищем по slug
                        $genre = Genre::find()->where(['slug' => $genreInput])->one();
                    }
                    if (!$genre) {
                        $errors['genres'] = ['Один или несколько жанров не найдены'];
                        break;
                    }
                    $validatedGenres[] = $genre->id;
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

        $game = new Game();
        $game->title = $data['title'];
        $game->slug = $data['slug'];
        $game->description = $data['description'] ?? null;
        $game->price = (int)$data['price'];
        $game->release_date = $data['release_date'];
        $game->age_rating = $data['age_rating'];
        $game->setPlatformsArray($data['platforms']);

        if (!$game->save()) {
            Yii::$app->response->statusCode = 422;
            return [
                'error' => [
                    'code' => 422,
                    'message' => 'Ошибка валидации',
                    'errors' => $game->errors,
                ]
            ];
        }

        if (!empty($validatedGenres)) {
            foreach ($validatedGenres as $genreId) {
                $gameGenre = new \app\models\GameGenre();
                $gameGenre->game_id = $game->id;
                $gameGenre->genre_id = $genreId;
                $gameGenre->save(false);
            }
        }

        $coverFile = UploadedFile::getInstanceByName('cover');
        if ($coverFile) {
            $this->uploadCover($game, $coverFile);
        }

        Yii::$app->response->statusCode = 201;
        return $this->formatSuccessResponse([
            'id' => $game->id,
            'title' => $game->title,
            'slug' => $game->slug,
            'platforms' => $game->getPlatformsArray(),
            'price' => $game->price,
            'release_date' => $game->release_date,
            'age_rating' => $game->age_rating,
            'cover_url' => $this->getCoverUrl($game),
            'created_at' => $game->created_at,
        ], 201);
    }

    public function actionUpdate($id)
    {
        if (!Yii::$app->user->identity || !Yii::$app->user->identity->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $game = Game::findOne($id);
        if (!$game) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        $data = Yii::$app->request->post();
        if (empty($data) && !empty($_POST)) {
            $data = $_POST;
        }
        if (empty($data)) {
            $data = Yii::$app->request->getBodyParams();
        }
        
        if (isset($data['title'])) {
            if (strlen($data['title']) < 3 || strlen($data['title']) > 200) {
                Yii::$app->response->statusCode = 422;
                return [
                    'error' => [
                        'code' => 422,
                        'message' => 'Ошибка валидации',
                        'errors' => ['title' => ['Название должно быть 3-200 символов']],
                    ]
                ];
            }
            $game->title = $data['title'];
        }

        if (isset($data['description'])) {
            if (strlen($data['description']) > 5000) {
                Yii::$app->response->statusCode = 422;
                return [
                    'error' => [
                        'code' => 422,
                        'message' => 'Ошибка валидации',
                        'errors' => ['description' => ['Описание максимум 5000 символов']],
                    ]
                ];
            }
            $game->description = $data['description'];
        }

        if (isset($data['price'])) {
            $price = is_numeric($data['price']) ? (float)$data['price'] : null;
            if ($price === null || $price < 0 || $price > 999999) {
                Yii::$app->response->statusCode = 422;
                return [
                    'error' => [
                        'code' => 422,
                        'message' => 'Ошибка валидации',
                        'errors' => ['price' => ['Цена должна быть 0-999999']],
                    ]
                ];
            }
            $game->price = (int)$price;
        }

        if (isset($data['platforms'])) {
            $allowedCodes = Platform::getAllowedCodes();
            $platformMap = Platform::getCodeToTitleMap();
            if (!is_array($data['platforms']) || count($data['platforms']) < 1) {
                Yii::$app->response->statusCode = 422;
                return [
                    'error' => [
                        'code' => 422,
                        'message' => 'Ошибка валидации',
                        'errors' => ['platforms' => ['Минимум одна платформа. Допустимые: ' . implode(', ', $allowedCodes)]],
                    ]
                ];
            }
            $platformTitles = [];
            foreach ($data['platforms'] as $p) {
                if (!in_array($p, $allowedCodes)) {
                    Yii::$app->response->statusCode = 422;
                    return [
                        'error' => [
                            'code' => 422,
                            'message' => 'Ошибка валидации',
                            'errors' => ['platforms' => ['Недопустимая платформа. Допустимые: ' . implode(', ', $allowedCodes)]],
                        ]
                    ];
                }
                $platformTitles[] = $platformMap[$p];
            }
            $game->setPlatformsArray($platformTitles);
        }

        if (!$game->save()) {
            Yii::$app->response->statusCode = 422;
            return [
                'error' => [
                    'code' => 422,
                    'message' => 'Ошибка валидации',
                    'errors' => $game->errors,
                ]
            ];
        }

        $coverFile = UploadedFile::getInstanceByName('cover');
        if ($coverFile) {
            $this->uploadCover($game, $coverFile);
        }

        return $this->formatSuccessResponse($this->serializeGame($game));
    }

    public function actionDelete($id)
    {
        if (!Yii::$app->user->identity || !Yii::$app->user->identity->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $game = Game::findOne($id);
        if (!$game) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        $hasActiveOrders = \app\models\Order::find()
            ->joinWith('items')
            ->where(['order_items.game_id' => $id])
            ->andWhere(['IN', 'orders.status', ['в обработке', 'подготовка', 'оплачен']])
            ->exists();

        $hasActivePreorders = \app\models\Preorder::find()
            ->where(['game_id' => $id])
            ->andWhere(['IN', 'status', ['подготовка', 'ожидание релиза']])
            ->exists();

        if ($hasActiveOrders || $hasActivePreorders) {
            Yii::$app->response->statusCode = 409;
            return [
                'error' => [
                    'code' => 409,
                    'message' => 'Удаление невозможно: есть активные заказы или предзаказы',
                ]
            ];
        }

        if (Setting::getBoolValue('DELETE_UNUSED_KEYS', true)) {
            \app\models\DigitalKey::deleteAll([
                'game_id' => $game->id,
                'status' => \app\models\DigitalKey::STATUS_PREPARING
            ]);
        }

        // Удаляем папку с обложкой игры
        $gamePath = Yii::getAlias('@webroot/uploads/covers/' . $game->id . '/');
        if (is_dir($gamePath)) {
            // Удаляем все файлы в папке
            $files = glob($gamePath . '*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            // Удаляем саму папку
            @rmdir($gamePath);
        }

        $game->delete();

        Yii::$app->response->statusCode = 204;
        return null;
    }

    private function uploadCover($game, $file)
    {
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
        if (!in_array($file->type, $allowedTypes)) {
            return;
        }

        $maxSize = Yii::$app->params['maxUploadSize'];
        if ($file->size > $maxSize || $file->size < 1024) {
            return;
        }

        $gamePath = Yii::getAlias('@webroot/uploads/covers/' . $game->id . '/');
        if (!is_dir($gamePath)) {
            mkdir($gamePath, 0755, true);
        }

        $extension = $file->extension;
        $fileName = 'cover.' . $extension;
        $fullPath = $gamePath . $fileName;

        // Удаляем старый файл обложки, если он существует
        $oldMedia = MediaFile::find()
            ->where(['game_id' => $game->id, 'type' => 'cover'])
            ->one();
        
        if ($oldMedia) {
            // Получаем путь к старому файлу из URL
            $oldPath = parse_url($oldMedia->url, PHP_URL_PATH);
            if ($oldPath) {
                $oldFullPath = Yii::getAlias('@webroot' . $oldPath);
                if (file_exists($oldFullPath)) {
                    @unlink($oldFullPath);
                }
            }
            // Удаляем запись из БД
            $oldMedia->delete();
        }

        if ($file->saveAs($fullPath)) {
            $url = Yii::$app->urlManager->createAbsoluteUrl('/uploads/covers/' . $game->id . '/' . $fileName);
            
            $media = new MediaFile();
            $media->game_id = $game->id;
            $media->type = 'cover';
            $media->url = $url;
            $media->mime_type = $file->type;
            $media->size_bytes = $file->size;
            $media->save();
        }
    }

    private function getCoverUrl($game)
    {
        $media = MediaFile::find()
            ->where(['game_id' => $game->id, 'type' => 'cover'])
            ->one();
        return $media ? $media->url : 'http://k-chulochy.xn--80ahdri7a.site/placeholder/cover.png';
    }

    private function serializeGame($game)
    {
        return [
            'id' => $game->id,
            'title' => $game->title,
            'slug' => $game->slug,
            'description' => $game->description,
            'price' => $game->price,
            'release_date' => $game->release_date,
            'age_rating' => $game->age_rating,
            'platforms' => $game->getPlatformsArray(),
            'genres' => array_map(function($g) { return ['id' => $g->id, 'name' => $g->name]; }, $game->genres),
            'cover_url' => $this->getCoverUrl($game),
        ];
    }
}

