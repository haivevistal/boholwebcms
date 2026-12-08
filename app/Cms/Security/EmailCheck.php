<?php

namespace App\Cms\Security;

use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Is this an email address someone can actually receive mail at? (2.21.0)
 *
 * Used by the registration form and available to extensions (App\Sdk\Account::emailProblem(), validation rule
 * "cms_email"). Checks, in order: the format, a typo in a well-known provider ("gmial.com"), throwaway inboxes,
 * addresses the admin blocks, and whether the domain has a mail server (MX, else an A/AAAA record).
 * Returns null when the address looks fine, otherwise a sentence for the visitor.
 *
 * Filter: email:check ($problem, $email) — return a sentence to refuse, null to accept.
 */
class EmailCheck
{
    /** Common providers and the misspellings people type for them. */
    public const TYPOS = [
        'gmail.com' => ['gmial.com', 'gmai.com', 'gmal.com', 'gmaill.com', 'gamil.com', 'gnail.com', 'gmail.co', 'gmail.con', 'gmail.cm', 'gmail.om', 'gmail.comm', 'gmailcom', 'gmail.cim', 'gmsil.com', 'gmali.com', 'gimail.com', 'gemail.com', 'gmail.ph'],
        'yahoo.com' => ['yaho.com', 'yahooo.com', 'yhoo.com', 'yahoo.co', 'yahoo.con', 'yaoo.com', 'yahho.com', 'yahoo.cm'],
        'hotmail.com' => ['hotmial.com', 'hotmal.com', 'hotmai.com', 'hotmail.co', 'hotmail.con', 'hotmil.com', 'hotamil.com', 'hotmaill.com'],
        'outlook.com' => ['outlok.com', 'outloo.com', 'outlook.co', 'outlook.con', 'outllok.com', 'otlook.com'],
        'icloud.com' => ['iclod.com', 'icloud.co', 'icloud.con', 'iclould.com', 'icoud.com'],
        'yahoo.com.ph' => ['yahoo.com.p', 'yahoo.ph'],
    ];

    /** Throwaway inbox services (add more with Configuration → General → Blocked email domains). */
    public const DISPOSABLE = [
        '10minutemail.com', '10minutemail.net', '20minutemail.com', '33mail.com', 'anonaddy.me', 'burnermail.io', 'byom.de',
        'discard.email', 'dispostable.com', 'dropmail.me', 'emailondeck.com', 'emailfake.com', 'emailtemporanea.net', 'fakeinbox.com',
        'fakemail.net', 'getairmail.com', 'getnada.com', 'guerrillamail.biz', 'guerrillamail.com', 'guerrillamail.de',
        'guerrillamail.info', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com', 'grr.la', 'harakirimail.com',
        'inboxbear.com', 'incognitomail.org', 'jetable.org', 'mail.tm', 'mail-temp.com', 'mailcatch.com', 'maildrop.cc',
        'mailinator.com', 'mailinator.net', 'mailinator2.com', 'mailnesia.com', 'mailpoof.com', 'mailsac.com', 'mintemail.com',
        'moakt.com', 'mohmal.com', 'mytemp.email', 'mytrashmail.com', 'nada.email', 'nowmymail.com', 'owlymail.com', 'sharklasers.com',
        'spam4.me', 'spambog.com', 'spamgourmet.com', 'spamex.com', 'tempail.com', 'tempinbox.com', 'tempm.com', 'tempmail.com',
        'tempmail.net', 'tempmail.plus', 'tempmailo.com', 'temp-mail.io', 'temp-mail.org', 'tempr.email', 'throwawaymail.com',
        'trashmail.com', 'trashmail.de', 'trashmail.net', 'trbvm.com', 'yopmail.com', 'yopmail.fr', 'yopmail.net', 'zetmail.com',
        'emltmp.com', 'tmpmail.org', 'tmpmail.net', 'tmail.ws', 'linshiyou.com', 'fexbox.org', 'rover.info', 'inboxkitten.com',
        'mailnull.com', 'spamherelots.com', 'trash-mail.com', 'wegwerfmail.de', 'einrot.com', 'cuvox.de', 'dayrep.com', 'fleckens.hu',
        'gustr.com', 'jourrapide.com', 'rhyta.com', 'superrito.com', 'teleworm.us', 'armyspy.com', 'pokemail.net', 'mvrht.net',
        'cock.li', 'mailbox.in.ua', 'tempmailaddress.com', 'fakemailgenerator.com', 'email-fake.com', 'generator.email', '1secmail.com',
        '1secmail.net', '1secmail.org', 'kzccv.com', 'qiott.com', 'wuuvo.com', 'icznn.com', 'vjuum.com', 'laafd.com', 'txcct.com',
    ];

    /** One check (the format and everything after it). */
    public static function problem(string $email, ?bool $dns = null): ?string
    {
        $problem = self::run(trim($email), $dns ?? (bool) Setting::get('email_check_domain', true));
        try {
            $problem = Hook::process('email:check', $problem, trim($email));
        } catch (Throwable) {
        }

        return is_string($problem) && $problem !== '' ? $problem : null;
    }

    protected static function run(string $email, bool $dns): ?string
    {
        if ($email === '' || strlen($email) > 190 || substr_count($email, '@') !== 1) {
            return __('Enter a valid email address, like name@example.com.');
        }
        [$local, $domain] = explode('@', $email);
        $domain = strtolower(rtrim($domain, '.'));
        $ascii = function_exists('idn_to_ascii') ? (idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $domain) : $domain;
        if ($local === '' || strlen($local) > 64 || str_starts_with($local, '.') || str_ends_with($local, '.') || str_contains($local, '..')
            || filter_var($local.'@'.$ascii, FILTER_VALIDATE_EMAIL) === false
            || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $ascii)) {
            return __('Enter a valid email address, like name@example.com.');
        }
        foreach (self::TYPOS as $right => $wrong) {
            if (in_array($domain, $wrong, true)) {
                return __('Did you mean :email? Check the address and try again.', ['email' => $local.'@'.$right]);
            }
        }
        $blocked = array_filter(array_map(fn ($d) => strtolower(trim($d, " \t.@")), preg_split('/[\s,]+/', (string) Setting::get('email_blocked_domains', ''))));
        $disposable = (bool) Setting::get('email_block_disposable', true) ? self::DISPOSABLE : [];
        foreach (array_merge($blocked, $disposable) as $bad) {
            if ($bad !== '' && ($ascii === $bad || str_ends_with($ascii, '.'.$bad))) {
                return in_array($bad, $blocked, true)
                    ? __('Email addresses at :domain can’t be used here. Use another address.', ['domain' => $domain])
                    : __('Throwaway email addresses can’t be used. Use an address you keep.');
            }
        }
        if ($dns && ! self::receivesMail($ascii)) {
            return __('The domain :domain doesn’t receive email. Check the address for typos.', ['domain' => $domain]);
        }

        return null;
    }

    /** MX record, or an A/AAAA record (mail can go there too). Unknown (no DNS on this server) counts as yes. */
    public static function receivesMail(string $domain): bool
    {
        if (! self::dnsWorks()) {
            return true;
        }

        return (bool) Cache::remember('cms:email:mx:'.md5($domain), 86400, function () use ($domain) {
            try {
                if (@checkdnsrr($domain.'.', 'MX')) {
                    return 1;
                }
                // A domain with a "null MX" (RFC 7505, "0 .") refuses mail.
                if (@checkdnsrr($domain.'.', 'A') || @checkdnsrr($domain.'.', 'AAAA')) {
                    return 1;
                }
            } catch (Throwable) {
                return 1;
            }

            return 0;
        });
    }

    /** Can this server look domains up at all? If not, the domain check is skipped instead of refusing everyone. */
    protected static function dnsWorks(): bool
    {
        if (! function_exists('checkdnsrr')) {
            return false;
        }

        return (bool) Cache::remember('cms:email:dns-works', 3600, fn () => (@checkdnsrr('gmail.com.', 'MX') || @checkdnsrr('outlook.com.', 'MX')) ? 1 : 0);
    }
}
