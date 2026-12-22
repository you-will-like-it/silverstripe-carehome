<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Security;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Cache\RateLimiter;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Security\Member;
use SilverStripe\Security\MemberAuthenticator\MemberAuthenticator;
use YouWillLikeIT\CareHome\Model\Audit\AuditLogEntry;
use YouWillLikeIT\CareHome\Service\AuditLogger;

/**
 * PIN login for /portal, /kuhinja and /portal/admin, plus a password step-up for administration.
 *
 * - Separate session namespace: a PIN login never creates a CMS session.
 * - Administration additionally requires the member's Silverstripe password once per session
 *   ("elevation"); it lapses after admin_idle_timeout without admin activity.
 * - Rate limited per client IP (LAN devices have distinct IPs).
 * - Session id regenerated on login (fixation), idle timeout + absolute lifetime.
 */
class PortalAuthenticator
{
    use Injectable;
    use Configurable;

    /** One session slot per area (portal / kitchen / admin codes), so all can be used in the same browser. */
    private const string SESSION_PREFIX = 'CareHomePortal_';

    private const string ELEVATION_KEY = 'CareHomePortalElevated';

    /** Failed attempts allowed per IP within lockout_seconds. */
    private static int $max_attempts = 8;

    private static int $lockout_seconds = 900;

    /** Logout after this many seconds without a request. Personal device per shift → generous. */
    private static int $idle_timeout = 7200;

    /** Hard session lifetime (longest shift + margin). */
    private static int $absolute_lifetime = 50400;

    /** Administration needs the password again after this many seconds without admin activity. */
    private static int $admin_idle_timeout = 1800;

    public function __construct(
        private readonly PinHasher $hasher,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    /**
     * One PIN login for all PIN areas: $permissionCodes in priority order (the area the user is on first).
     * On success the worker is signed into every listed area they have access to; 'area' is the first match,
     * so the caller can redirect there (e.g. a kitchen PIN entered on /portal lands on /kuhinja).
     *
     * @param list<string> $permissionCodes
     * @return array{member:?Member, error:?string, area:?string}
     */
    public function attempt(HTTPRequest $request, string $pin, array $permissionCodes): array
    {
        $limiter = $this->limiter($request);
        if (!$limiter->canAccess()) {
            $minutes = (int) ceil($limiter->getTimeToReset() / 60);

            return ['member' => null, 'area' => null, 'error' => _t(
                __CLASS__ . '.LOCKED',
                'Previše pokušaja. Pokušajte ponovo za {minutes} min.',
                ['minutes' => max(1, $minutes)]
            )];
        }

        $pin = trim($pin);
        $member = null;
        if ($this->hasher->isValidFormat($pin)) {
            /** @var Member|null $member */
            $member = Member::get()->filter('WorkerPinLookup', $this->hasher->lookup($pin))->first();
        }

        $granted = $member
            ? array_values(array_filter($permissionCodes, static fn (string $code): bool => CareHomePermissions::check($code, $member)))
            : [];

        // the user only sees "wrong PIN"; the real reason goes to the audit log
        $reason = match (true) {
            !$member => 'unknown_pin',
            !$member->PortalEnabled => 'portal_disabled',
            $member->isLockedOut() => 'locked_out',
            $granted === [] => 'missing_permission',
            default => null,
        };
        if ($reason !== null) {
            $limiter->hit();
            $this->auditLogger->logEvent(
                AuditLogEntry::ACTION_LOGIN_FAILED,
                _t(__CLASS__ . '.AUDIT_FAILED', 'Neuspjela PIN prijava'),
                $member,
                ['permissions' => $permissionCodes, 'reason' => $reason]
            );

            return ['member' => null, 'area' => null, 'error' => _t(__CLASS__ . '.INVALID', 'Pogrešan PIN.')];
        }

        $limiter->clearAttempts();
        $session = $request->getSession();
        $session->regenerateSessionId();
        $now = time();
        foreach ($granted as $code) {
            $session->set(self::sessionKey($code), [
                'memberID' => (int) $member->ID,
                'loginAt' => $now,
                'lastSeen' => $now,
            ]);
        }

        $this->auditLogger->logEvent(
            AuditLogEntry::ACTION_LOGIN,
            _t(__CLASS__ . '.AUDIT_LOGIN', 'PIN prijava'),
            $member,
            ['permissions' => $granted]
        );

        return ['member' => $member, 'error' => null, 'area' => $granted[0]];
    }

    /**
     * Current worker or null (expired / revoked / missing permission). Touches lastSeen.
     */
    public function currentWorker(HTTPRequest $request, string $permissionCode): ?Member
    {
        $session = $request->getSession();
        $data = $session->get(self::sessionKey($permissionCode));
        if (!is_array($data) || empty($data['memberID'])) {
            return null;
        }

        $now = time();
        $idle = (int) static::config()->get('idle_timeout');
        $lifetime = (int) static::config()->get('absolute_lifetime');
        if ($now - (int) ($data['lastSeen'] ?? 0) > $idle || $now - (int) ($data['loginAt'] ?? 0) > $lifetime) {
            $session->clear(self::sessionKey($permissionCode));

            return null;
        }

        /** @var Member|null $member */
        $member = Member::get()->byID((int) $data['memberID']);
        // PIN removed, PIN login disabled or access to this area revoked after login → session is void
        if (!$member || !$member->isPortalWorker() || !CareHomePermissions::check($permissionCode, $member)) {
            $session->clear(self::sessionKey($permissionCode));

            return null;
        }

        $data['lastSeen'] = $now;
        $session->set(self::sessionKey($permissionCode), $data);

        return $member;
    }

    public function logout(HTTPRequest $request, ?Member $member, string $permissionCode): void
    {
        if ($member) {
            $this->auditLogger->logEvent(
                AuditLogEntry::ACTION_LOGOUT,
                _t(__CLASS__ . '.AUDIT_LOGOUT', 'PIN odjava'),
                $member
            );
        }
        $session = $request->getSession();
        // sign out of every PIN area (shared tablets)
        foreach (array_unique([...CareHomePermissions::PIN_AREAS, $permissionCode]) as $code) {
            $session->clear(self::sessionKey($code));
        }
        $session->clear(self::ELEVATION_KEY);
        $session->regenerateSessionId();
    }

    /**
     * Worker signed in (PIN) with at least one administration permission.
     */
    public function currentAdmin(HTTPRequest $request): ?Member
    {
        foreach (CareHomePermissions::ADMIN_AREAS as $code) {
            if ($member = $this->currentWorker($request, $code)) {
                return $member;
            }
        }

        return null;
    }

    /**
     * Password step-up still valid for this member? Touches the idle timer.
     */
    public function isElevated(HTTPRequest $request, Member $member): bool
    {
        $session = $request->getSession();
        $data = $session->get(self::ELEVATION_KEY);
        if (!is_array($data) || (int) ($data['memberID'] ?? 0) !== (int) $member->ID) {
            return false;
        }
        if (time() - (int) ($data['lastSeen'] ?? 0) > (int) static::config()->get('admin_idle_timeout')) {
            $session->clear(self::ELEVATION_KEY);

            return false;
        }
        $data['lastSeen'] = time();
        $session->set(self::ELEVATION_KEY, $data);

        return true;
    }

    /**
     * Confirms the member's Silverstripe password. Returns an error message or null on success.
     */
    public function elevate(HTTPRequest $request, Member $member, string $password): ?string
    {
        $limiter = $this->limiter($request);
        if (!$limiter->canAccess()) {
            return _t(
                __CLASS__ . '.LOCKED',
                'Previše pokušaja. Pokušajte ponovo za {minutes} min.',
                ['minutes' => max(1, (int) ceil($limiter->getTimeToReset() / 60))]
            );
        }

        /** @var MemberAuthenticator $authenticator */
        $authenticator = Injector::inst()->get(MemberAuthenticator::class);
        $result = $authenticator->checkPassword($member, $password);
        if (!$result->isValid()) {
            $limiter->hit();
            $member->registerFailedLogin();
            $this->auditLogger->logEvent(
                AuditLogEntry::ACTION_LOGIN_FAILED,
                _t(__CLASS__ . '.AUDIT_ELEVATE_FAILED', 'Neuspjela potvrda lozinkom (administracija)'),
                $member,
                ['reason' => $member->isLockedOut() ? 'locked_out' : 'wrong_password']
            );

            return $member->isLockedOut()
                ? _t(__CLASS__ . '.ACCOUNT_LOCKED', 'Nalog je privremeno zaključan zbog previše pogrešnih lozinki.')
                : _t(__CLASS__ . '.WRONG_PASSWORD', 'Pogrešna lozinka. Ako lozinku nemate, postavlja je administrator.');
        }

        $limiter->clearAttempts();
        $session = $request->getSession();
        $session->regenerateSessionId();
        $session->set(self::ELEVATION_KEY, ['memberID' => (int) $member->ID, 'at' => time(), 'lastSeen' => time()]);
        $this->auditLogger->logEvent(
            AuditLogEntry::ACTION_LOGIN,
            _t(__CLASS__ . '.AUDIT_ELEVATE', 'Potvrda lozinkom (administracija)'),
            $member
        );

        return null;
    }

    /**
     * Member allowed to use an admin-only page (PDF report, QR print) from the frontend:
     * PIN session with $permissionCode + valid password step-up.
     */
    public function elevatedMember(HTTPRequest $request, string $permissionCode): ?Member
    {
        $member = $this->currentWorker($request, $permissionCode);

        return $member && $this->isElevated($request, $member) ? $member : null;
    }

    public function dropElevation(HTTPRequest $request): void
    {
        $request->getSession()->clear(self::ELEVATION_KEY);
    }

    private static function sessionKey(string $permissionCode): string
    {
        return self::SESSION_PREFIX . $permissionCode;
    }

    private function limiter(HTTPRequest $request): RateLimiter
    {
        return RateLimiter::create(
            'carehome-pin-' . sha1((string) $request->getIP()),
            (int) static::config()->get('max_attempts'),
            // RateLimiter decay is expressed in minutes
            max(1, (int) ceil((int) static::config()->get('lockout_seconds') / 60))
        );
    }
}
