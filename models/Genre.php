<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * Genre model
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $created_at
 */
class Genre extends ActiveRecord
{
    public static function tableName()
    {
        return 'genres';
    }

    public function rules()
    {
        return [
            [['name', 'slug'], 'required'],
            [['slug'], 'unique'],
            [['name', 'slug'], 'string', 'max' => 100],
            [['slug'], 'match', 'pattern' => '/^[a-z0-9-]+$/', 'message' => 'Slug должен содержать только латинские буквы, цифры и дефисы'],
        ];
    }
}

