<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * GameGenre model (junction table)
 *
 * @property int $game_id
 * @property int $genre_id
 *
 * @property Game $game
 * @property Genre $genre
 */
class GameGenre extends ActiveRecord
{
    public static function tableName()
    {
        return 'game_genres';
    }

    public function rules()
    {
        return [
            [['game_id', 'genre_id'], 'required'],
            [['game_id', 'genre_id'], 'integer'],
        ];
    }

    public function getGame()
    {
        return $this->hasOne(Game::class, ['id' => 'game_id']);
    }

    public function getGenre()
    {
        return $this->hasOne(Genre::class, ['id' => 'genre_id']);
    }
}

