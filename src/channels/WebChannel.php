<?php

namespace webzop\notifications\channels;

use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use webzop\notifications\Channel;
use webzop\notifications\model\WebPushSubscription;
use webzop\notifications\Notification;

/**
 * Class WebChannel
 *
 * @package webzop\notifications\channels
 */
class WebChannel extends Channel
{

    /**
     * enable/disable web channel notification
     * @var bool
     */
    public $enable = true;

    /**
     * enable/disable web channel notification
     * @var bool
     */
    public $reuseVAPIDHeaders = true;

    /**
     * contains authentication data
     * @var array
     */
    public $auth = array();


    /**
     * config for WebPush API
     * @var array
     */
    public $config = [];

    /**
     * default options for Notification API
     * @var array
     */
    protected $options = [];


    /**
     * default data to push
     * @var array
     */
    protected $data = [];


    /**
     * WebChannel constructor.
     *
     * @param $id
     * @param array $config
     */
    public function __construct($id, $config = [])
    {
        parent::__construct($id, $config);
        $this->setDefaultOptions();
        $this->setDefaultData();
    }

    /**
     * setup default options
     */
    public function setDefaultOptions()
    {
        $this->options = [
            //'TTL' => 300,                                   // defaults to 4 weeks (Time To Live in Seconds)
            'urgency' => Notification::PRIORITY_NORMAL,     // protocol defaults to "normal" (can be "very-low", "low", "normal", or "high")
            'batchSize' => 200,                             // defaults to 1000
        ];
    }

    public function setDefaultData()
    {
        $this->data = [
            'requireInteraction' => true

//            'vibrate' => [200, 100, 200, 100, 400],

//            "actions" => array(
//                array(
//                    "action" => "yes",
//                    "title" => "Yes",
//                    "icon" => "images/yes.png",
//                ),
//                array(
//                    "action" => "no",
//                    "title" => "No",
//                    "icon" => "images/no.png",
//                ),
//            ),

//            'icon' => 'images/ccard.png',
//            'image' => '',
//            'badge' => '',

        ];
    }


    /**
     * {@inheritdoc}
     */
    public function sendNotification($notification)
    {
        if (!$this->enable) {
            return false;
        }

        $user_id = $notification->getUserId();
        $subscriptions = WebPushSubscription::getUserSubscriptions($user_id);

        if (!$subscriptions) {
            return false;
        }

        // No redirects: a push service never answers with one, and following it would send the
        // request to a host that WebPushSubscription::isPushServiceEndpoint() never checked.
        $webPush = new WebPush($this->auth, [], 30, ['allow_redirects' => false]);
        $webPush->setReuseVAPIDHeaders($this->reuseVAPIDHeaders);
        $webPush->setDefaultOptions($this->options);
        $webPush->setAutomaticPadding(false);       // fix for firefox (doesn't work with default)


        $options = array_merge($this->options, array(
            'urgency' => $notification->getPriority(),
            'TTL' => $notification->getTTL(),
        ));

        $payload = array_merge(
            $this->data,
            $notification->getData(),
            array(
                'title' => $notification->getTitle(),
                'body' => $notification->description ?: $notification->getDescription()
            )
        );

        if ($tag = $notification->getTag()) {
            $payload['tag'] = $tag;
        }


        // Queue every device, then send them in one flush(): its reports are what the loop below
        // reads. sendOneNotification() would send each one at once and consume its report, leaving
        // flush() nothing — no success and no expired subscription ever seen.
        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification($subscription, json_encode($payload), $options);
        }

        // result will be true if at least one notification reach the recipient
        $result = false;

        /**
         * Check sent results
         * @var MessageSentReport $report
         */
        foreach ($webPush->flush() as $report) {
            $endpoint = $report->getRequest()->getUri()->__toString();

            if ($report->isSuccess()) {
                //echo "[v] Message sent successfully for subscription {$endpoint}.";
                $result = true;
            } else {
                //echo "[x] Message failed to sent for subscription {$endpoint}: {$report->getReason()}";

                // also available (to get more info)

                /** @var RequestInterface $requestToPushService */
                //$requestToPushService = $report->getRequest();

                /** @var ResponseInterface $responseOfPushService */
                //$responseOfPushService = $report->getResponse();

                /** @var string $failReason */
                //$failReason = $report->getReason();

                /** @var bool $isTheEndpointWrongOrExpired */
                $isTheEndpointWrongOrExpired = $report->isSubscriptionExpired();

                if ($isTheEndpointWrongOrExpired) {

                    // remove expired subscriptions
                    $subscriber = WebPushSubscription::findOne(['endpoint' => $endpoint]);

                    if ($subscriber) {
                        $subscriber->delete();
                    }
                }
            }
        }

        return $result;
    }
}
