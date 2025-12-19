<?php

namespace app\controllers;

use Yii;
use yii\rest\ActiveController;
use yii\web\Response;

class BaseRestController extends ActiveController
{
    public function behaviors()
    {
        $behaviors = parent::behaviors();
        
        // Убираем authenticator по умолчанию, добавим в дочерних контроллерах где нужно
        unset($behaviors['authenticator']);
        
        // Формат ответа JSON
        $behaviors['contentNegotiator']['formats']['application/json'] = Response::FORMAT_JSON;
        
        return $behaviors;
    }
    
    /**
     * Форматирование ответа с ошибкой по ТЗ
     */
    protected function formatErrorResponse($code, $message, $errors = [])
    {
        Yii::$app->response->statusCode = $code;
        
        $response = [
            'error' => [
                'code' => $code,
                'message' => $message,
            ]
        ];
        
        if (!empty($errors)) {
            $response['error']['errors'] = $errors;
        }
        
        return $response;
    }
    
    /**
     * Форматирование успешного ответа
     */
    protected function formatSuccessResponse($data, $statusCode = 200)
    {
        Yii::$app->response->statusCode = $statusCode;
        return ['data' => $data];
    }
}


