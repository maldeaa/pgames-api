<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * PromoCode model
 *
 * @property int $id
 * @property string $code
 * @property string $discount_type
 * @property float $discount_value
 * @property int|null $max_uses
 * @property int $times_used
 * @property float|null $min_order_amount
 * @property int $is_active
 * @property string|null $starts_at
 * @property string|null $ends_at
 * @property string $created_at
 */
class PromoCode extends ActiveRecord
{
    const TYPE_PERCENT = 'percent';
    const TYPE_FIXED = 'fixed';

    public static function tableName()
    {
        return 'promo_codes';
    }

    public function rules()
    {
        return [
            [['code', 'discount_type', 'discount_value'], 'required'],
            [['code'], 'unique'],
            [['code'], 'string', 'min' => 3, 'max' => 20],
            [['code'], 'match', 'pattern' => '/^[A-Za-z0-9-]+$/'],
            [['discount_type'], 'in', 'range' => [self::TYPE_PERCENT, self::TYPE_FIXED]],
            [['discount_value', 'min_order_amount'], 'number'],
            [['max_uses', 'times_used'], 'integer'],
            [['is_active'], 'boolean'],
        ];
    }

    public function isActive()
    {
        if (!$this->is_active) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        if ($this->starts_at && $now < $this->starts_at) {
            return false;
        }
        if ($this->ends_at && $now > $this->ends_at) {
            return false;
        }
        if ($this->max_uses && $this->times_used >= $this->max_uses) {
            return false;
        }
        return true;
    }
}

