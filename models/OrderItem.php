<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use app\models\Platform;

/**
 * OrderItem model
 *
 * @property int $id
 * @property string $order_id
 * @property int $game_id
 * @property string $platform
 * @property int $quantity
 * @property int $unit_price
 * @property int $subtotal Generated
 *
 * @property Order $order
 * @property Game $game
 */
class OrderItem extends ActiveRecord
{
    public static function tableName()
    {
        return 'order_items';
    }

    public function rules()
    {
        return [
            [['order_id', 'game_id', 'platform', 'quantity', 'unit_price'], 'required'],
            [['game_id', 'quantity', 'unit_price'], 'integer'],
            [['platform'], 'validatePlatform'],
        ];
    }

    public function validatePlatform($attribute, $params)
    {
        $allowedTitles = Platform::getAllowedTitles();
        if (!in_array($this->$attribute, $allowedTitles)) {
            $this->addError($attribute, 'Недопустимая платформа');
        }
    }

    public function getOrder()
    {
        return $this->hasOne(Order::class, ['id' => 'order_id']);
    }

    public function getGame()
    {
        return $this->hasOne(Game::class, ['id' => 'game_id']);
    }
}

