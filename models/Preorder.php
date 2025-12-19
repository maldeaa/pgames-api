<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * Preorder model
 *
 * @property int $id
 * @property int $user_id
 * @property int $game_id
 * @property string $status
 * @property string $release_date
 * @property string|null $bonus_details
 * @property string|null $notification_sent_at
 * @property string $created_at
 * @property string $updated_at
 *
 * @property User $user
 * @property Game $game
 */
class Preorder extends ActiveRecord
{
    const STATUS_PREPARING = 'подготовка';
    const STATUS_WAITING = 'ожидание релиза';
    const STATUS_AVAILABLE = 'доступно';
    const STATUS_DELIVERED = 'выдан';
    const STATUS_CANCELLED = 'отменен';

    public static function tableName()
    {
        return 'preorders';
    }

    public function rules()
    {
        return [
            [['user_id', 'game_id', 'release_date'], 'required'],
            [['user_id', 'game_id'], 'integer'],
            [['status'], 'in', 'range' => [
                self::STATUS_PREPARING, self::STATUS_WAITING,
                self::STATUS_AVAILABLE, self::STATUS_DELIVERED, self::STATUS_CANCELLED
            ]],
            [['release_date'], 'date', 'format' => 'php:Y-m-d'],
            [['bonus_details'], 'string', 'max' => 255],
            [['user_id', 'game_id'], 'unique', 'targetAttribute' => ['user_id', 'game_id']],
        ];
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public function getGame()
    {
        return $this->hasOne(Game::class, ['id' => 'game_id']);
    }
}

