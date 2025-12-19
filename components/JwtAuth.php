<?php

namespace app\components;

use Yii;
use yii\filters\auth\HttpBearerAuth;
use app\models\AuthToken;
use app\models\User;

class JwtAuth extends HttpBearerAuth
{
    public function authenticate($user, $request, $response)
    {
        $authHeader = $request->getHeaders()->get($this->header);
        
        if ($authHeader !== null && preg_match($this->pattern, $authHeader, $matches)) {
            $token = $matches[1];
            
            // Ищем токен в БД
            $authToken = AuthToken::find()
                ->where(['token' => $token])
                ->andWhere(['>', 'expires_at', date('Y-m-d H:i:s')])
                ->andWhere(['revoked_at' => null])
                ->one();
            
            if ($authToken && !$authToken->isExpired() && !$authToken->isRevoked()) {
                $identity = User::findIdentity($authToken->user_id);
                
                if ($identity !== null && !$identity->isBlocked()) {
                    $user->switchIdentity($identity);
                    return $identity;
                }
            }
        }
        
        return null;
    }
}


