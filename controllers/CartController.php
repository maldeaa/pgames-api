<?php

namespace app\controllers;

use Yii;
use app\controllers\BaseRestController;
use app\models\Cart;
use app\models\CartItem;
use app\models\Game;
use yii\web\ForbiddenHttpException;
use yii\web\ConflictHttpException;

class CartController extends BaseRestController
{
    public $modelClass = Cart::class;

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

    public function actionIndex()
    {
        $user = Yii::$app->user->identity;
        
        // Проверка блокировки
        if ($user->isBlocked()) {
            throw new ForbiddenHttpException('Учётная запись заблокирована');
        }
        
        $cart = Cart::find()
            ->where(['user_id' => $user->id, 'status' => Cart::STATUS_ACTIVE])
            ->one();

        if (!$cart) {
            $cart = new Cart();
            $cart->user_id = $user->id;
            $cart->status = Cart::STATUS_ACTIVE;
            $cart->save();
        }

        $items = [];
        foreach ($cart->items as $item) {
            $items[] = [
                'id' => $item->id,
                'game_id' => $item->game_id,
                'title' => $item->game->title,
                'platform' => $item->platform,
                'quantity' => $item->quantity,
                'price' => $item->unit_price,
                'subtotal' => $item->subtotal,
            ];
        }

        return $this->formatSuccessResponse([
            'cart_id' => $cart->id,
            'items' => $items,
            'total' => $cart->getTotal(),
        ]);
    }

    public function actionAddItem()
    {
        $user = Yii::$app->user->identity;
        
        // Проверка блокировки
        if ($user->isBlocked()) {
            throw new ForbiddenHttpException('Учётная запись заблокирована');
        }
        
        $data = Yii::$app->request->getBodyParams();
        $errors = [];

        if (empty($data['game_id']) || !is_numeric($data['game_id'])) {
            $errors['game_id'] = ['ID игры обязателен'];
        } else {
            $game = Game::findOne($data['game_id']);
            if (!$game || !$game->is_active) {
                $errors['game_id'] = ['Игра не найдена'];
            }
        }

        if (empty($data['quantity']) || !is_numeric($data['quantity']) || $data['quantity'] < 1 || $data['quantity'] > 10) {
            $errors['quantity'] = ['Количество должно быть 1-10'];
        }

        $allowedCodes = \app\models\Platform::getAllowedCodes();
        $platformCode = $data['platform'] ?? null;
        $platformTitle = null;
        if (empty($platformCode) || !in_array($platformCode, $allowedCodes)) {
            $errors['platform'] = ['Недопустимая платформа. Допустимые: ' . implode(', ', $allowedCodes)];
        } elseif (isset($game)) {
            // Конвертируем код платформы в title (в БД хранится title)
            $platformMap = \app\models\Platform::getCodeToTitleMap();
            $platformTitle = $platformMap[$platformCode] ?? null;
            if (!$platformTitle) {
                $errors['platform'] = ['Недопустимая платформа. Допустимые: ' . implode(', ', $allowedCodes)];
            } else {
                $gamePlatforms = $game->getPlatformsArray();
                if (!in_array($platformTitle, $gamePlatforms)) {
                    $errors['platform'] = ['Игра недоступна на данной платформе'];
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


        $cart = Cart::find()
            ->where(['user_id' => $user->id, 'status' => Cart::STATUS_ACTIVE])
            ->one();

        if (!$cart) {
            $cart = new Cart();
            $cart->user_id = $user->id;
            $cart->status = Cart::STATUS_ACTIVE;
            $cart->save();
        }

        $cartItem = CartItem::find()
            ->where(['cart_id' => $cart->id, 'game_id' => $data['game_id'], 'platform' => $platformTitle])
            ->one();

        if ($cartItem) {
            $cartItem->quantity = min(10, $cartItem->quantity + (int)$data['quantity']);
            $cartItem->save(false);
        } else {
            $cartItem = new CartItem();
            $cartItem->cart_id = $cart->id;
            $cartItem->game_id = (int)$data['game_id'];
            $cartItem->platform = $platformTitle;
            $cartItem->quantity = (int)$data['quantity'];
            $cartItem->unit_price = $game->price;
            $cartItem->save(false);
        }

        // Перезагружаем корзину полностью, чтобы обновить связь items
        $cart = Cart::findOne($cart->id);
        
        $items = [];
        foreach ($cart->items as $item) {
            $items[] = [
                'id' => $item->id,
                'game_id' => $item->game_id,
                'title' => $item->game->title,
                'platform' => $item->platform,
                'quantity' => $item->quantity,
                'price' => $item->unit_price,
                'subtotal' => $item->subtotal,
            ];
        }

        return $this->formatSuccessResponse([
            'cart_id' => $cart->id,
            'items' => $items,
            'total' => $cart->getTotal(),
        ]);
    }

    public function actionRemoveItem($id)
    {
        $user = Yii::$app->user->identity;
        
        // Проверка блокировки
        if ($user->isBlocked()) {
            throw new ForbiddenHttpException('Учётная запись заблокирована');
        }
        
        $cart = Cart::find()
            ->where(['user_id' => $user->id, 'status' => Cart::STATUS_ACTIVE])
            ->one();
        
        if (!$cart) {
            throw new \yii\web\NotFoundHttpException('Ресурс не найден');
        }
        
        $cartItem = CartItem::find()
            ->where(['id' => (int)$id, 'cart_id' => $cart->id])
            ->one();

        if (!$cartItem) {
            throw new \yii\web\NotFoundHttpException('Ресурс не найден');
        }

        if ($cartItem->quantity > 1) {
            $cartItem->quantity--;
            $cartItem->save(false);
        } else {
            $cartItem->delete();
        }

        Yii::$app->response->statusCode = 204;
        return null;
    }
}

