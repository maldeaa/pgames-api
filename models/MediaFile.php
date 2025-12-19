<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;

class MediaFile extends ActiveRecord
{
    public static function tableName()
    {
        return 'media_files';
    }
}

