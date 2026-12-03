<?php

namespace webzop\notifications\controllers;

use webzop\notifications\model\WebPushSubscription;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\Response;

class WebPushNotificationController extends Controller
{
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['@'],
                        'actions' => ['subscribe', 'unsubscribe'],
                    ],
                    [
                        'allow' => true,
                        'actions' => ['service-worker']
                    ],
                ]
            ],
            // The subscription is read from the raw body whatever its content type, so the CSRF
            // token (sent by web-notifications.js) is what stops another site from posting one
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'subscribe' => ['POST'],
                    'unsubscribe' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * @return object the decoded subscription sent by web-notifications.js
     * @throws BadRequestHttpException
     */
    protected function readSubscription()
    {
        $decoded = json_decode(Yii::$app->request->getRawBody());
        if (!is_object($decoded) || !isset($decoded->endpoint) || !is_string($decoded->endpoint)) {
            throw new BadRequestHttpException('Missing subscription data');
        }
        return $decoded;
    }


    /**
     * subscribe action
     */
    public function actionSubscribe()
    {
        $userId = null;
        if(Yii::$app->getUser()) {
            $userId = Yii::$app->getUser()->getId();
        }

        $subscription = Yii::$app->request->getRawBody();
        $endpoint = $this->readSubscription()->endpoint;

        // check if exists a subscriber with the same endpoint
        $subscriber = WebPushSubscription::findOne(['endpoint' => $endpoint]);

        $message = '';

        if($subscriber) {
            $subscriber->subscription = $subscription;
            $message = 'user subscription updated';
        }
        else {
            $subscriber = new WebPushSubscription();
            $subscriber->subscription = $subscription;
            $subscriber->endpoint = $endpoint;
            $subscriber->user_id = $userId;
            $message = 'user subscribed';
        }

        // An endpoint that is not a known push service is refused: the server would send to it.
        if (!$subscriber->save()) {
            throw new BadRequestHttpException(implode(' ', $subscriber->getFirstErrors()));
        }

        $response = Yii::$app->response;
        $response->format = \yii\web\Response::FORMAT_JSON;
        $response->data = [
            'success' => true,
            'message' => $message
        ];

        return;
    }


    /**
     * unsubscribe action
     */
    public function actionUnsubscribe()
    {
        $endpoint = $this->readSubscription()->endpoint;

        $subscriber = WebPushSubscription::findOne(['endpoint' => $endpoint]);

        if($subscriber) {
            $subscriber->delete();
        }

        $response = Yii::$app->response;
        $response->format = \yii\web\Response::FORMAT_JSON;
        $response->data = [
            'success' => true,
            'message' => 'user unsubscribed'
        ];
    }


    /**
     * @return \yii\console\Response|Response
     */
    public function actionServiceWorker() {
        $app_root = Yii::getAlias("@app");

        $filepath = '/service-worker.js';

        $module = Yii::$app->getModule('notifications');

        if(!empty($module->channels['web']['config']['serviceWorkerFilepath'])) {
            $filepath = $module->channels['web']['config']['serviceWorkerFilepath'];
        }

        // The script is served from this action's path, which is also the widest scope the browser
        // allows it by default; the widget registers it for the whole application.
        Yii::$app->response->headers->set('Service-Worker-Allowed', Yii::$app->request->getBaseUrl() . '/');

        return Yii::$app->response->sendFile($app_root . $filepath);
    }

}
