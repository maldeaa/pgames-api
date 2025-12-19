<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;

class Platform extends ActiveRecord
{
    public static function tableName()
    {
        return 'platforms';
    }

    public function rules()
    {
        return [
            [['code', 'title'], 'required'],
            [['code'], 'unique'],
            [['code'], 'string', 'max' => 32],
            [['title'], 'string', 'max' => 100],
        ];
    }

    public static function getAllowedCodes()
    {
        return static::find()->select('code')->column();
    }

    public static function getAllowedTitles()
    {
        return static::find()->select('title')->column();
    }

    public static function getCodeToTitleMap()
    {
        return static::find()->select(['code', 'title'])->indexBy('code')->column();
    }
}

