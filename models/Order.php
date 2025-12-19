<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use yii\behaviors\TimestampBehavior;
use yii\db\Expression;

/**
 * Order model
 *
 * @property string $id UUID
 * @property int $user_id
 * @property string $cart_id
 * @property int|null $promo_id
 * @property string $payment_method
 * @property string $status
 * @property float $amount
 * @property float $discount
 * @property string $currency
 * @property string $idempotency_key UUID
 * @property string $region
 * @property string $created_at
 * @property string $updated_at
 * @property string|null $paid_at
 * @property string|null $canceled_at
 *
 * @property User $user
 * @property Cart $cart
 * @property PromoCode $promo
 * @property OrderItem[] $items
 * @property DigitalKey[] $keys
 */
class Order extends ActiveRecord
{
    const STATUS_PROCESSING = 'в обработке';
    const STATUS_PREPARING = 'подготовка';
    const STATUS_PAID = 'оплачен';
    const STATUS_DELIVERED = 'доставлен';
    const STATUS_CANCELED = 'отменен';
    const STATUS_ERROR = 'ошибка';

    public static function tableName()
    {
        return 'orders';
    }

    public function behaviors()
    {
        return [
            [
                'class' => TimestampBehavior::class,
                'createdAtAttribute' => 'created_at',
                'updatedAtAttribute' => 'updated_at',
                'value' => new Expression('NOW()'),
            ],
        ];
    }

    public function rules()
    {
        return [
            [['user_id', 'cart_id', 'payment_method', 'amount', 'idempotency_key', 'region'], 'required'],
            [['user_id', 'promo_id'], 'integer'],
            [['amount', 'discount'], 'number'],
            [['payment_method'], 'in', 'range' => ['card', 'wallet', 'bank_transfer']],
            [['status'], 'in', 'range' => [
                self::STATUS_PROCESSING, self::STATUS_PREPARING, self::STATUS_PAID,
                self::STATUS_DELIVERED, self::STATUS_CANCELED, self::STATUS_ERROR
            ]],
            [['idempotency_key'], 'unique'],
            [['region'], 'string', 'length' => 2],
        ];
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public function getCart()
    {
        return $this->hasOne(Cart::class, ['id' => 'cart_id']);
    }

    public function getPromo()
    {
        return $this->hasOne(PromoCode::class, ['id' => 'promo_id']);
    }

    public function getItems()
    {
        return $this->hasMany(OrderItem::class, ['order_id' => 'id']);
    }

    public function getKeys()
    {
        return $this->hasMany(DigitalKey::class, ['order_id' => 'id']);
    }
}

