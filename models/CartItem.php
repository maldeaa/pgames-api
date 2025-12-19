<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use app\models\Platform;

/**
 * CartItem model
 *
 * @property int $id
 * @property string $cart_id
 * @property int $game_id
 * @property string $platform
 * @property int $quantity
 * @property int $unit_price
 * @property int $subtotal Generated
 * @property string|null $region_restriction
 * @property string $created_at
 *
 * @property Cart $cart
 * @property Game $game
 */
class CartItem extends ActiveRecord
{
    public static function tableName()
    {
        return 'cart_items';
    }

    public function rules()
    {
        return [
            [['cart_id', 'game_id', 'platform', 'quantity', 'unit_price'], 'required'],
            [['game_id', 'quantity', 'unit_price'], 'integer'],
            [['quantity'], 'integer', 'min' => 1, 'max' => 10],
            [['platform'], 'validatePlatform'],
            [['cart_id', 'game_id', 'platform'], 'unique', 'targetAttribute' => ['cart_id', 'game_id', 'platform']],
        ];
    }

    public function validatePlatform($attribute, $params)
    {
        $allowedTitles = Platform::getAllowedTitles();
        if (!in_array($this->$attribute, $allowedTitles)) {
            $this->addError($attribute, 'Недопустимая платформа');
        }
    }

    public function getCart()
    {
        return $this->hasOne(Cart::class, ['id' => 'cart_id']);
    }

    public function getGame()
    {
        return $this->hasOne(Game::class, ['id' => 'game_id']);
    }
}

