<?php

namespace webzop\notifications\model;

use ErrorException;
use Minishlink\WebPush\Subscription;
use Yii;
use yii\db\ActiveRecord;

/**
 * A browser subscribed to web push notifications.
 *
 * @property int $id
 * @property string $subscription the JSON `Subscription::create()` reads
 * @property string $endpoint
 * @property int|null $user_id
 */
class WebPushSubscription extends ActiveRecord implements WebNotificationRecipient
{
    /**
     * The hosts of the browsers' push services: an endpoint must be one of them or a subdomain of
     * one, over https on the default port.
     *
     * `WebChannel` sends every notification with a request from this server to the stored endpoint,
     * and the endpoint comes from the browser. Without this check, any user allowed to subscribe
     * could make the server send requests to a host of their choosing, internal ones included
     * (SSRF). An application whose users' browsers use another push service adds its host here,
     * e.g. in its bootstrap.
     *
     * @var string[]
     */
    public static $pushServiceHosts = [
        'fcm.googleapis.com',                // Chrome, Edge on Android, Samsung Internet, Opera
        'updates.push.services.mozilla.com', // Firefox
        'notify.windows.com',                // Edge on Windows (*.notify.windows.com)
        'push.apple.com',                    // Safari and every iOS browser (web.push.apple.com)
    ];

    public static function tableName()
    {
        return '{{%web_push_subscription}}';
    }

    public function rules()
    {
        return [
            [['subscription', 'endpoint'], 'required'],
            ['endpoint', 'string', 'max' => 500],
            ['endpoint', 'validatePushService'],
            ['user_id', 'integer'],
        ];
    }

    /**
     * Validates that the attribute is the endpoint of a known push service.
     *
     * @param string $attribute
     */
    public function validatePushService($attribute)
    {
        if (!static::isPushServiceEndpoint($this->$attribute)) {
            $this->addError($attribute, 'The endpoint is not a known push service.');
        }
    }

    /**
     * Whether a URL is the endpoint of a known push service ({@see $pushServiceHosts}): https, the
     * default port, no credentials, and a host that is one of the services or a subdomain of one.
     *
     * @param mixed $url
     * @return bool
     */
    public static function isPushServiceEndpoint($url)
    {
        if (!is_string($url)) {
            return false;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower(isset($parts['scheme']) ? $parts['scheme'] : '') !== 'https') {
            return false;
        }
        if (isset($parts['port']) || isset($parts['user']) || isset($parts['pass']) || empty($parts['host'])) {
            return false;
        }
        $host = rtrim(strtolower($parts['host']), '.');
        foreach (static::$pushServiceHosts as $service) {
            $suffix = '.' . $service;
            if ($host === $service || substr($host, -strlen($suffix)) === $suffix) {
                return true;
            }
        }

        return false;
    }

    /**
     * @inheritDoc
     *
     * A stored subscription whose endpoint is not a known push service is left out (and logged):
     * rows written before the endpoint was validated are never sent to.
     *
     * @throws ErrorException
     */
    public static function getUserSubscriptions($user_id = null) {

        $query = self::find();

        if($user_id) {
            $query->where(['user_id' => $user_id]);
        }

        $subscriptions = $query
            ->orderBy('id')
            ->all();


        $result = array();
        foreach($subscriptions as $subscription) {

            if($subscription->subscription) {
                $data = json_decode($subscription->subscription, true);
                $endpoint = is_array($data) && isset($data['endpoint']) ? $data['endpoint'] : null;
                if (!static::isPushServiceEndpoint($endpoint)) {
                    Yii::warning(
                        "Web push subscription {$subscription->id} skipped: its endpoint is not a known push service.",
                        __METHOD__
                    );
                    continue;
                }
                $result[] = Subscription::create($data);
            }

        }

        return $result;
    }

}
