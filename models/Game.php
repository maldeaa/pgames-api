<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use yii\behaviors\TimestampBehavior;
use yii\db\Expression;
use app\models\Platform;

/**
 * Game model
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string|null $description
 * @property int $price
 * @property string $currency
 * @property string $release_date
 * @property string $age_rating
 * @property string $platforms JSON
 * @property string|null $license_expires_at
 * @property int $is_active
 * @property string $created_at
 * @property string $updated_at
 * @property string|null $deleted_at
 *
 * @property GameGenre[] $gameGenres
 * @property Genre[] $genres
 */
class Game extends ActiveRecord
{
    public static function tableName()
    {
        return 'games';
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
            [['title', 'slug', 'price', 'release_date', 'age_rating', 'platforms'], 'required'],
            [['price'], 'integer', 'min' => 0, 'max' => 999999],
            [['title'], 'string', 'min' => 3, 'max' => 200],
            [['slug'], 'string', 'min' => 3, 'max' => 100],
            [['slug'], 'unique'],
            [['slug'], 'match', 'pattern' => '/^[a-z0-9_-]+$/'],
            [['description'], 'string', 'max' => 5000],
            [['age_rating'], 'in', 'range' => ['0+', '6+', '12+', '16+', '18+']],
            [['platforms'], 'validatePlatforms'],
            [['is_active'], 'boolean'],
            [['release_date', 'license_expires_at'], 'date', 'format' => 'php:Y-m-d'],
        ];
    }

    public function validatePlatforms($attribute, $params)
    {
        $platforms = json_decode($this->$attribute, true);
        if (!is_array($platforms) || count($platforms) < 1) {
            $this->addError($attribute, 'Игра должна принадлежать минимум одной платформе');
            return;
        }
        $allowedTitles = Platform::getAllowedTitles();
        $allowedCodes = Platform::getAllowedCodes();
        $codeToTitleMap = Platform::getCodeToTitleMap();
        
        foreach ($platforms as $platform) {
            // Проверяем, является ли это кодом или title
            $isCode = in_array($platform, $allowedCodes);
            $isTitle = in_array($platform, $allowedTitles);
            
            if (!$isCode && !$isTitle) {
                $this->addError($attribute, "Недопустимая платформа: {$platform}");
                return;
            }
            
            // Если это код, конвертируем в title для хранения
            if ($isCode && isset($codeToTitleMap[$platform])) {
                // Заменяем код на title в массиве
                $key = array_search($platform, $platforms);
                if ($key !== false) {
                    $platforms[$key] = $codeToTitleMap[$platform];
                }
            }
        }
        
        // Обновляем platforms с нормализованными titles
        $this->$attribute = json_encode($platforms, JSON_UNESCAPED_UNICODE);
    }

    public function getGameGenres()
    {
        return $this->hasMany(GameGenre::class, ['game_id' => 'id']);
    }

    public function getGenres()
    {
        return $this->hasMany(Genre::class, ['id' => 'genre_id'])
            ->viaTable('game_genres', ['game_id' => 'id']);
    }

    public function getPlatformsArray()
    {
        return json_decode($this->platforms, true) ?: [];
    }

    public function setPlatformsArray($platforms)
    {
        $this->platforms = json_encode($platforms, JSON_UNESCAPED_UNICODE);
    }
}

