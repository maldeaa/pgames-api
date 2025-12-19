<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * AuthToken model
 *
 * @property int $id
 * @property int $user_id
 * @property string $token
 * @property string|null $user_agent
 * @property string|null $ip_address
 * @property string $expires_at
 * @property string|null $revoked_at
 * @property string $created_at
 *
 * @property User $user
 */
class AuthToken extends ActiveRecord
{
    public static function tableName()
    {
        return 'auth_tokens';
    }

    public function rules()
    {
        return [
            [['user_id', 'token', 'expires_at'], 'required'],
            [['user_id'], 'integer'],
            [['token'], 'string', 'length' => 64],
            [['token'], 'unique'],
            [['expires_at', 'revoked_at', 'created_at'], 'safe'],
        ];
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public function isExpired()
    {
        // Используем MySQL NOW() для корректного сравнения с учетом часового пояса БД
        $now = static::getDb()->createCommand("SELECT NOW()")->queryScalar();
        return strtotime($this->expires_at) < strtotime($now);
    }

    public function isRevoked()
    {
        return $this->revoked_at !== null;
    }

    public function revoke()
    {
        // Используем MySQL NOW() для корректной работы с часовым поясом БД
        $this->revoked_at = static::getDb()->createCommand("SELECT NOW()")->queryScalar();
        return $this->save(false);
    }
}

