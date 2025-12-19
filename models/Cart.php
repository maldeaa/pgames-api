<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use yii\behaviors\TimestampBehavior;
use yii\db\Expression;

/**
 * Cart model
 *
 * @property string $id UUID
 * @property int $user_id
 * @property string $status
 * @property string $created_at
 * @property string $updated_at
 *
 * @property User $user
 * @property CartItem[] $items
 */
class Cart extends ActiveRecord
{
    const STATUS_ACTIVE = 'active';
    const STATUS_ORDERED = 'ordered';
    const STATUS_ABANDONED = 'abandoned';

    public static function tableName()
    {
        return 'carts';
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
            [['user_id'], 'required'],
            [['user_id'], 'integer'],
            [['status'], 'in', 'range' => [self::STATUS_ACTIVE, self::STATUS_ORDERED, self::STATUS_ABANDONED]],
        ];
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public function getItems()
    {
        return $this->hasMany(CartItem::class, ['cart_id' => 'id']);
    }

    public function getTotal()
    {
        $total = 0;
        foreach ($this->items as $item) {
            $total += $item->subtotal;
        }
        return $total;
    }
}

