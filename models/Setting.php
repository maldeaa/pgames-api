<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;

class Setting extends ActiveRecord
{
    public static function tableName()
    {
        return 'settings';
    }

    public static function getValue($key, $default = null)
    {
        $setting = static::findOne(['key' => $key]);
        return $setting ? $setting->value : $default;
    }

    public static function getBoolValue($key, $default = false)
    {
        $value = static::getValue($key, $default);
        return $value === 'true' || $value === true || $value === '1' || $value === 1;
    }
}

