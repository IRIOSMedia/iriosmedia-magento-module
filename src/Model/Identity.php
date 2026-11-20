<?php
declare(strict_types=1);

namespace Irios\Media\Model;

/**
 * IRIOS Media uids of a logged-in customer: CRM (customer id), EMAIL_SHA_256 (SHA-256 of the trimmed, lowercased
 * email) and PHONE_SHA_256 (SHA-256 of the phone in E.164), the same as the IRIOS Media plugin for WooCommerce and the
 * sync service. Pure, so it can be tested.
 */
class Identity
{
    private const BROWSER_PREFIX = 'fc:';

    /** Keys of the uids in the sync API (Api\FeedInterface), by IRIOS Media namespace */
    public const KEYS = ['CRM' => 'crm', 'EMAIL_SHA_256' => 'email_sha256', 'PHONE_SHA_256' => 'phone_sha256'];

    /**
     * The email is only hashed when it looks like one (it has an "@"): anything else would be a uid that matches no
     * shopper.
     *
     * @return list<array{namespace: string, uid: string}>
     */
    public static function uids(?int $customerId, ?string $email, ?string $phoneE164 = null): array
    {
        $uids = [];
        if ($customerId) {
            $uids[] = ['namespace' => 'CRM', 'uid' => (string) $customerId];
        }
        $email = mb_strtolower(trim((string) $email), 'UTF-8');
        if ($email !== '' && str_contains($email, '@')) {
            $uids[] = ['namespace' => 'EMAIL_SHA_256', 'uid' => hash('sha256', $email)];
        }
        if ($phoneE164 !== null && preg_match('/^\+[1-9][0-9]{7,14}$/', $phoneE164) === 1) {
            $uids[] = ['namespace' => 'PHONE_SHA_256', 'uid' => hash('sha256', $phoneE164)];
        }
        return $uids;
    }

    /**
     * uids as the sync API serves them: {crm?, email_sha256?, phone_sha256?, browser_id?}. The browser id is the UUID of
     * the irs1P cookie (browserUid), left out unless it is one.
     *
     * @param list<array{namespace: string, uid: string}> $uids
     * @return array<string, string>
     */
    public static function keyed(array $uids, mixed $browserId = null): array
    {
        $keyed = [];
        foreach ($uids as $uid) {
            if (isset(self::KEYS[$uid['namespace']])) {
                $keyed[self::KEYS[$uid['namespace']]] = $uid['uid'];
            }
        }
        if (is_string($browserId) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $browserId) === 1) {
            $keyed['browser_id'] = $browserId;
        }
        return $keyed;
    }

    /**
     * Phone in E.164 with libphonenumber (the customer's country, else the store's); without that library, only a
     * phone already written in international format (+34…, 0034…). Null if it cannot be converted.
     */
    public static function e164(?string $phone, ?string $country): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }
        if (class_exists(\libphonenumber\PhoneNumberUtil::class)) {
            try {
                $util = \libphonenumber\PhoneNumberUtil::getInstance();
                $number = $util->parse($phone, $country ? strtoupper($country) : null);
                return $util->isValidNumber($number) ? $util->format($number, \libphonenumber\PhoneNumberFormat::E164) : null;
            } catch (\Throwable) {
                return null;
            }
        }
        $international = str_starts_with($phone, '+') || str_starts_with((string) preg_replace('/[^0-9+]/', '', $phone), '00');
        $digits = (string) preg_replace('/^00/', '', (string) preg_replace('/[^0-9]/', '', $phone));
        return $international && preg_match('/^[1-9][0-9]{7,14}$/', $digits) === 1 ? '+' . $digits : null;
    }

    /** Browser uuid from the irs1P cookie ("fc:<uuid>"), lowercased and without the prefix; null if missing or tampered. */
    public static function browserUid(?string $cookie): ?string
    {
        if ($cookie === null || !str_starts_with($cookie, self::BROWSER_PREFIX)) {
            return null;
        }
        $uuid = substr($cookie, strlen(self::BROWSER_PREFIX));
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) === 1 ? strtolower($uuid) : null;
    }
}
