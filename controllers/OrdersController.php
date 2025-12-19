<?php

namespace app\controllers;

use Yii;
use app\controllers\BaseRestController;
use app\models\Order;
use app\models\OrderItem;
use app\models\Cart;
use app\models\CartItem;
use app\models\PromoCode;
use app\models\DigitalKey;
use yii\web\ForbiddenHttpException;
use yii\web\ConflictHttpException;
use yii\web\BadRequestHttpException;

class OrdersController extends BaseRestController
{
    public $modelClass = Order::class;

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
        $orders = Order::find()
            ->where(['user_id' => $user->id])
            ->orderBy(['created_at' => SORT_DESC])
            ->all();

        $result = [];
        foreach ($orders as $order) {
            $result[] = [
                'id' => $order->id,
                'status' => $order->status,
                'amount' => $order->amount,
                'discount' => $order->discount,
                'created_at' => $order->created_at,
            ];
        }

        return $this->formatSuccessResponse($result);
    }

    public function actionView($id)
    {
        $user = Yii::$app->user->identity;
        $order = Order::find()
            ->where(['id' => $id, 'user_id' => $user->id])
            ->one();

        if (!$order) {
            throw new \yii\web\NotFoundHttpException('Ресурс не найден');
        }

        $items = [];
        foreach ($order->items as $item) {
            $items[] = [
                'game_id' => $item->game_id,
                'title' => $item->game->title,
                'platform' => $item->platform,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'subtotal' => $item->subtotal,
            ];
        }

        return $this->formatSuccessResponse([
            'id' => $order->id,
            'status' => $order->status,
            'amount' => $order->amount,
            'discount' => $order->discount,
            'items' => $items,
            'created_at' => $order->created_at,
        ]);
    }

    /**
     * Оплата заказа пользователем
     * POST /api/orders/<id>/pay
     */
    public function actionPay($id)
    {
        $user = Yii::$app->user->identity;
        
        // Проверка блокировки
        if ($user->isBlocked()) {
            throw new ForbiddenHttpException('Учётная запись заблокирована');
        }
        
        $order = Order::find()
            ->where(['id' => $id, 'user_id' => $user->id])
            ->one();

        if (!$order) {
            throw new NotFoundHttpException('Ресурс не найден');
        }

        // Проверяем, что заказ можно оплатить
        if ($order->status === Order::STATUS_PAID) {
            throw new ConflictHttpException('Заказ уже оплачен');
        }

        if ($order->status === Order::STATUS_DELIVERED) {
            throw new BadRequestHttpException('Нельзя оплатить уже доставленный заказ');
        }

        if ($order->status === Order::STATUS_CANCELED) {
            throw new BadRequestHttpException('Нельзя оплатить отменённый заказ');
        }

        // Оплачиваем заказ
        $order->status = Order::STATUS_PAID;
        $order->paid_at = date('Y-m-d H:i:s');
        
        if (!$order->save(false)) {
            throw new \Exception('Ошибка оплаты заказа');
        }

        return $this->formatSuccessResponse([
            'id' => $order->id,
            'status' => $order->status,
            'amount' => $order->amount,
            'discount' => $order->discount,
            'paid_at' => $order->paid_at,
            'updated_at' => $order->updated_at,
        ]);
    }

    public function actionCreate()
    {
        $user = Yii::$app->user->identity;
        
        // Проверка блокировки
        if ($user->isBlocked()) {
            throw new ForbiddenHttpException('Учётная запись заблокирована');
        }
        
        $data = Yii::$app->request->getBodyParams();
        $errors = [];

        if (empty($data['cart_id'])) {
            $errors['cart_id'] = ['ID корзины обязателен'];
        } else {
            $cart = Cart::find()
                ->where(['id' => $data['cart_id'], 'user_id' => $user->id, 'status' => Cart::STATUS_ACTIVE])
                ->one();
            if (!$cart) {
                $errors['cart_id'] = ['Корзина не найдена'];
            } elseif (count($cart->items) === 0) {
                $errors['cart_id'] = ['Корзина пуста'];
            }
        }

        $allowed = ['card', 'wallet', 'bank_transfer'];
        if (empty($data['payment_method']) || !in_array($data['payment_method'], $allowed)) {
            $errors['payment_method'] = ['Недопустимый способ оплаты. Допустимые: ' . implode(', ', $allowed)];
        }

        $idempotencyKey = Yii::$app->request->getHeaders()->get('Idempotency-Key');
        if (empty($idempotencyKey)) {
            // Генерируем UUID-совместимый ключ (36 символов)
            $idempotencyKey = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                mt_rand(0, 0xffff), mt_rand(0, 0xffff),
                mt_rand(0, 0xffff),
                mt_rand(0, 0x0fff) | 0x4000,
                mt_rand(0, 0x3fff) | 0x8000,
                mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
            );
        }
        
        if (Order::find()->where(['idempotency_key' => $idempotencyKey])->exists()) {
            throw new ConflictHttpException('Заказ с таким ключом уже существует');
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

        $promo = null;
        if (!empty($data['promo_code'])) {
            $promo = PromoCode::find()
                ->where(['code' => $data['promo_code']])
                ->one();
            if (!$promo || !$promo->isActive()) {
                throw new BadRequestHttpException('Промокод недействителен');
            }
        }

        $total = $cart->getTotal();
        $discount = 0;

        if ($promo) {
            if ($promo->discount_type === PromoCode::TYPE_PERCENT) {
                $discount = $total * ($promo->discount_value / 100);
            } else {
                $discount = $promo->discount_value;
            }
            $discount = min($discount, $total);
        }

        $amount = $total - $discount;

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $order = new Order();
            // Генерируем UUID для заказа
            $order->id = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                mt_rand(0, 0xffff), mt_rand(0, 0xffff),
                mt_rand(0, 0xffff),
                mt_rand(0, 0x0fff) | 0x4000,
                mt_rand(0, 0x3fff) | 0x8000,
                mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
            );
            $order->user_id = $user->id;
            $order->cart_id = $cart->id;
            $order->promo_id = $promo ? $promo->id : null;
            $order->payment_method = $data['payment_method'];
            $order->status = Order::STATUS_PROCESSING;
            $order->amount = $amount;
            $order->discount = $discount;
            $order->idempotency_key = $idempotencyKey;
            $order->region = $user->region;

            if (!$order->save(false)) {
                $errors = $order->errors;
                throw new \Exception('Ошибка создания заказа: ' . json_encode($errors));
            }

            foreach ($cart->items as $cartItem) {
                $orderItem = new OrderItem();
                $orderItem->order_id = $order->id;
                $orderItem->game_id = $cartItem->game_id;
                $orderItem->platform = $cartItem->platform;
                $orderItem->quantity = $cartItem->quantity;
                $orderItem->unit_price = $cartItem->unit_price;
                if (!$orderItem->save(false)) {
                    throw new \Exception('Ошибка создания позиции заказа: ' . json_encode($orderItem->errors));
                }
            }

            if ($promo) {
                $promo->times_used++;
                $promo->save(false);
            }

            $cart->status = Cart::STATUS_ORDERED;
            $cart->save(false);

            if ($data['payment_method'] === 'card') {
                $order->status = Order::STATUS_PAID;
                $order->paid_at = date('Y-m-d H:i:s');
                $order->save(false);
            }

            $transaction->commit();

            Yii::$app->response->statusCode = 201;
            return $this->formatSuccessResponse([
                'order_id' => $order->id,
                'status' => $order->status,
                'amount' => $order->amount,
                'discount' => $order->discount,
                'created_at' => $order->created_at,
            ], 201);
        } catch (\Exception $e) {
            $transaction->rollBack();
            if ($e instanceof ConflictHttpException || $e instanceof BadRequestHttpException) {
                throw $e;
            }
            // Логируем реальную ошибку для отладки
            Yii::error('Order creation error: ' . $e->getMessage(), 'orders');
            Yii::$app->response->statusCode = 500;
            return [
                'error' => [
                    'code' => 500,
                    'message' => 'Ошибка создания заказа: ' . $e->getMessage(),
                ]
            ];
        }
    }

    /**
     * Просмотр незавершённых заказов (для администраторов)
     * GET /api/orders/pending
     */
    public function actionPending()
    {
        $user = Yii::$app->user->identity;
        if (!$user || !$user->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        // Находим оплаченные заказы, у которых ещё не выданы ключи
        // Используем прямое значение строки для надёжности
        $allPaidOrders = Order::find()
            ->where(['status' => 'оплачен'])
            ->with(['user', 'items.game'])
            ->orderBy(['created_at' => SORT_ASC])
            ->all();

        $orderIdsWithDeliveredKeys = DigitalKey::find()
            ->select('order_id')
            ->where(['status' => 'выдан'])
            ->distinct()
            ->column();

        $orders = [];
        foreach ($allPaidOrders as $order) {
            // Если у заказа нет выданных ключей, добавляем в список
            if (!in_array($order->id, $orderIdsWithDeliveredKeys)) {
                $orders[] = $order;
            }
        }

        $result = [];
        foreach ($orders as $order) {
            $items = [];
            foreach ($order->items as $item) {
                $items[] = [
                    'game_id' => $item->game_id,
                    'game_title' => $item->game ? $item->game->title : 'Неизвестная игра',
                    'platform' => $item->platform,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                ];
            }

            $result[] = [
                'id' => $order->id,
                'user_id' => $order->user_id,
                'user_name' => $order->user ? ($order->user->first_name . ' ' . $order->user->last_name) : 'Неизвестный пользователь',
                'user_email' => $order->user ? $order->user->email : '',
                'status' => $order->status,
                'amount' => $order->amount,
                'discount' => $order->discount,
                'payment_method' => $order->payment_method,
                'items' => $items,
                'created_at' => $order->created_at,
                'paid_at' => $order->paid_at,
            ];
        }

        return $this->formatSuccessResponse($result);
    }

    /**
     * Доставка ключа заказа (только для администраторов)
     * POST /api/orders/<id>/deliver
     */
    public function actionDeliver($id)
    {
        $user = Yii::$app->user->identity;
        if (!$user || !$user->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён');
        }

        $order = Order::find()
            ->where(['id' => $id])
            ->with(['items.game'])
            ->one();

        if (!$order) {
            throw new \yii\web\NotFoundHttpException('Ресурс не найден');
        }

        // Проверяем статус заказа
        if ($order->status === Order::STATUS_DELIVERED) {
            throw new ConflictHttpException('Заказ уже доставлен');
        }

        if ($order->status !== Order::STATUS_PAID) {
            throw new BadRequestHttpException('Заказ не оплачен. Текущий статус: ' . $order->status);
        }

        // Проверяем, что игра уже вышла
        $game = $order->items[0]->game ?? null;
        if ($game && $game->release_date > date('Y-m-d')) {
            throw new BadRequestHttpException('Игра еще не вышла. Дата релиза: ' . $game->release_date);
        }

        $existingKey = DigitalKey::find()
            ->where(['order_id' => $order->id, 'status' => DigitalKey::STATUS_DELIVERED])
            ->one();

        if ($existingKey) {
            throw new ConflictHttpException('Ключ уже выдан');
        }

        // Сначала проверяем, есть ли уже привязанный к этому заказу ключ
        $key = DigitalKey::find()
            ->where(['order_id' => $order->id, 'status' => DigitalKey::STATUS_PREPARING])
            ->one();

        if (!$key) {
            // Ищем ничейный ключ на складе (order_id IS NULL)
            // Важно: ключи с order_id != NULL уже заняты другими заказами, их нельзя использовать
            $key = DigitalKey::find()
                ->where(['game_id' => $order->items[0]->game_id, 'platform' => $order->items[0]->platform, 'status' => DigitalKey::STATUS_PREPARING])
                ->andWhere(['IS', 'order_id', null])
                ->one();

            if (!$key) {
                throw new ConflictHttpException('Недостаточно ключей на складе');
            }

            // Привязываем ключ к заказу (теперь он занят этим заказом)
            $key->order_id = $order->id;
            $key->save(false);
        }

        $key->status = DigitalKey::STATUS_DELIVERED;
        $key->delivered_at = date('Y-m-d H:i:s');
        $key->save();

        // Меняем статус заказа на "доставлен"
        $order->status = Order::STATUS_DELIVERED;
        $order->save(false);

        return $this->formatSuccessResponse([
            'order_id' => $order->id,
            'code' => $key->code,
            'status' => 'выдан',
            'delivered_at' => $key->delivered_at,
            'order_status' => $order->status,
        ]);
    }

    private function generateKeyCode()
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 3; $i++) {
            if ($i > 0) $code .= '-';
            for ($j = 0; $j < 5; $j++) {
                $code .= $chars[rand(0, strlen($chars) - 1)];
            }
        }
        return $code;
    }
}

