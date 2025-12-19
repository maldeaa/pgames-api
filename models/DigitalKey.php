<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use app\models\Platform;

/**
 * DigitalKey model
 *
 * @property int $id
 * @property string|null $order_id NULL для ключей на складе, UUID заказа после привязки
 * @property int $game_id
 * @property string $platform
 * @property string $code
 * @property string $status
 * @property string|null $delivered_at
 * @property string|null $activated_at
 * @property string|null $metadata JSON
 * @property string $created_at
 *
 * @property Order|null $order
 * @property Game $game
 */
class DigitalKey extends ActiveRecord
{
    const STATUS_PREPARING = 'подготовка';
    const STATUS_DELIVERED = 'выдан';
    const STATUS_ACTIVATED = 'активирован';
    const STATUS_ANNULLED = 'аннулирован';

    public static function tableName()
    {
        return 'digital_keys';
    }

    public function rules()
    {
        return [
            [['game_id', 'platform', 'code'], 'required'],
            [['order_id'], 'string', 'length' => 36],
            [['game_id'], 'integer'],
            [['code'], 'unique'],
            [['code'], 'string', 'max' => 64],
            [['platform'], 'validatePlatform'],
            [['status'], 'in', 'range' => [
                self::STATUS_PREPARING, self::STATUS_DELIVERED,
                self::STATUS_ACTIVATED, self::STATUS_ANNULLED
            ]],
        ];
    }

    public function getOrder()
    {
        return $this->hasOne(Order::class, ['id' => 'order_id']);
    }

    public function getGame()
    {
        return $this->hasOne(Game::class, ['id' => 'game_id']);
    }

    public function validatePlatform($attribute, $params)
    {
        $allowed = Platform::getAllowedCodes();
        if (!in_array($this->$attribute, $allowed)) {
            $this->addError($attribute, 'Недопустимая платформа');
        }
    }
}

