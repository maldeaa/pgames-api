<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use yii\behaviors\TimestampBehavior;
use yii\db\Expression;

/**
 * Profile model
 *
 * @property int $user_id
 * @property string $avatar_url
 * @property string $timezone
 * @property string $language
 * @property int $notify_email
 * @property int $notify_push
 * @property int $notify_promotions
 * @property string $created_at
 * @property string $updated_at
 *
 * @property User $user
 */
class Profile extends ActiveRecord
{
    public static function tableName()
    {
        return 'profiles';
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
            [['user_id'], 'unique'],
            [['avatar_url'], 'string', 'max' => 255],
            [['timezone'], 'string', 'max' => 64],
            [['language'], 'string', 'length' => 2],
            [['notify_email', 'notify_push', 'notify_promotions'], 'boolean'],
        ];
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }
}

