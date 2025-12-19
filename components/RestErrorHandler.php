<?php

namespace app\components;

use Yii;
use yii\web\ErrorHandler;
use yii\web\Response;

class RestErrorHandler extends ErrorHandler
{
    protected function renderException($exception)
    {
        if (Yii::$app->has('response')) {
            $response = Yii::$app->getResponse();
            $response->clear();
        } else {
            $response = new Response();
        }
        
        $response->format = Response::FORMAT_JSON;
        
        // Обработка различных типов ошибок по ТЗ
        if ($exception instanceof \yii\web\HttpException) {
            $response->setStatusCode($exception->statusCode);
            $message = $exception->getMessage();
            
            // Специальные сообщения по ТЗ
            if ($exception->statusCode == 403) {
                $message = Yii::$app->user->isGuest 
                    ? 'Требуется авторизация' 
                    : 'Доступ запрещён';
            } elseif ($exception->statusCode == 404) {
                $message = 'Ресурс не найден';
            } elseif ($exception->statusCode == 401) {
                $message = 'Неверные учётные данные';
            }
            
            $response->data = [
                'error' => [
                    'code' => $exception->statusCode,
                    'message' => $message,
                ]
            ];
        } elseif ($exception instanceof \yii\web\UnauthorizedHttpException) {
            $response->setStatusCode(401);
            $response->data = [
                'error' => [
                    'code' => 401,
                    'message' => 'Требуется авторизация',
                ]
            ];
        } elseif ($exception instanceof \yii\web\ForbiddenHttpException) {
            $response->setStatusCode(403);
            $response->data = [
                'error' => [
                    'code' => 403,
                    'message' => Yii::$app->user->isGuest 
                        ? 'Требуется авторизация' 
                        : 'Доступ запрещён',
                ]
            ];
        } elseif ($exception instanceof \yii\web\NotFoundHttpException) {
            $response->setStatusCode(404);
            $response->data = [
                'error' => [
                    'code' => 404,
                    'message' => 'Ресурс не найден',
                ]
            ];
        } else {
            $response->setStatusCode(500);
            $response->data = [
                'error' => [
                    'code' => 500,
                    'message' => YII_DEBUG ? $exception->getMessage() : 'Внутренняя ошибка сервера',
                ]
            ];
        }
        
        $response->send();
    }
}


