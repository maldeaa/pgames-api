<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use yii\behaviors\TimestampBehavior;
use yii\db\Expression;
use app\models\Platform;

/**
 * Review model
 *
 * @property int $id
 * @property int $game_id
 * @property int $user_id
 * @property int $rating
 * @property string $comment
 * @property int $hours_played
 * @property string $platform
 * @property int $spoiler
 * @property string|null $tags JSON
 * @property string $status
 * @property int|null $moderated_by
 * @property string|null $moderated_at
 * @property string|null $moderation_reason
 * @property string $created_at
 * @property string $updated_at
 *
 * @property Game $game
 * @property User $user
 * @property User $moderator
 */
class Review extends ActiveRecord
{
    const STATUS_PENDING = 'pending';
    const STATUS_PUBLISHED = 'опубликован';
    const STATUS_REJECTED = 'отклонен';
    const STATUS_DELETED = 'удален';

    public static function tableName()
    {
        return 'reviews';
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
            [['game_id', 'user_id', 'rating', 'comment', 'hours_played', 'platform'], 'required'],
            [['game_id', 'user_id', 'rating', 'hours_played', 'moderated_by'], 'integer'],
            [['rating'], 'integer', 'min' => 1, 'max' => 10],
            [['hours_played'], 'integer', 'min' => 0],
            [['comment'], 'string', 'min' => 20, 'max' => 2000],
            [['platform'], 'validatePlatform'],
            [['spoiler'], 'boolean'],
            [['status'], 'in', 'range' => [self::STATUS_PENDING, self::STATUS_PUBLISHED, self::STATUS_REJECTED, self::STATUS_DELETED]],
            [['moderation_reason'], 'in', 'range' => ['spam', 'offensive', 'fake', 'other']],
            [['game_id', 'user_id'], 'unique', 'targetAttribute' => ['game_id', 'user_id']],
            [['tags'], 'validateTags'],
        ];
    }

    public function validateTags($attribute, $params)
    {
        if ($this->$attribute === null) {
            return;
        }
        $tags = json_decode($this->$attribute, true);
        if (!is_array($tags) || count($tags) > 5) {
            $this->addError($attribute, 'Максимум 5 тегов');
            return;
        }
        foreach ($tags as $tag) {
            if (!is_string($tag) || strlen($tag) < 2 || strlen($tag) > 30) {
                $this->addError($attribute, 'Каждый тег должен быть строкой 2-30 символов');
                return;
            }
        }
    }

    public function getGame()
    {
        return $this->hasOne(Game::class, ['id' => 'game_id']);
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public function getModerator()
    {
        return $this->hasOne(User::class, ['id' => 'moderated_by']);
    }

    public function getTagsArray()
    {
        return json_decode($this->tags, true) ?: [];
    }

    public function setTagsArray($tags)
    {
        $this->tags = json_encode($tags, JSON_UNESCAPED_UNICODE);
    }

    public function validatePlatform($attribute, $params)
    {
        $allowed = Platform::getAllowedCodes();
        if (!in_array($this->$attribute, $allowed)) {
            $this->addError($attribute, 'Недопустимая платформа');
        }
    }
}

