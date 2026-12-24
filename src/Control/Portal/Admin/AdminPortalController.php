<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal\Admin;

use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\IdentityStore;
use SilverStripe\Security\Member;
use SilverStripe\Security\MemberAuthenticator\MemberAuthenticator;
use SilverStripe\Security\Security;
use YouWillLikeIT\CareHome\Control\Portal\AbstractPortalController;
use YouWillLikeIT\CareHome\Control\Portal\AreaLinks;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;
use YouWillLikeIT\CareHome\Model\Audit\AuditLogEntry;
use YouWillLikeIT\CareHome\Service\AuditContext;
use YouWillLikeIT\CareHome\Service\AuditLogger;

/**
 * Frontend administration: /uprava (url_segment configurable).
 *
 * Sign-in with e-mail + password through the regular Silverstripe authenticator (same session,
 * lockout and login-attempt rules as the CMS); PINs are for workers only. Sections are shown per
 * permission: CAREHOME_ADMIN (residents, facility, menu, templates, users), CAREHOME_REPORTS
 * (reports), CAREHOME_AUDIT (audit log). Sections are configurable for add-on modules.
 */
class AdminPortalController extends AbstractPortalController
{
    private static string $url_segment = 'uprava';

    private static array $allowed_actions = [
        'index',
        'login',
        'logout',
        'section',
    ];

    private static array $url_handlers = [
        'login' => 'login',
        'logout' => 'logout',
        '$Section!/$SectionAction/$ID/$OtherID' => 'section',
    ];

    /**
     * key => section class, in menu order. Add-ons: append in YAML.
     *
     * @var array<string,class-string<AdminSection>>
     */
    private static array $sections = [
        'residents' => Section\ResidentSection::class,
        'facility' => Section\FacilitySection::class,
        'templates' => Section\TemplateSection::class,
        'menu' => Section\MenuSection::class,
        'users' => Section\UserSection::class,
        'reports' => Section\ReportSection::class,
        'audit' => Section\AuditSection::class,
    ];

    private const string LAST_EMAIL_KEY = 'CareHomeAdminLastEmail';

    private ?Member $admin = null;

    private bool $adminResolved = false;

    /** @var array<string,AdminSection>|null */
    private ?array $sectionInstances = null;

    private ?AdminSection $currentSection = null;

    protected function permissionCode(): string
    {
        return CareHomePermissions::ADMIN;
    }

    protected function auditChannel(): string
    {
        return AuditContext::CHANNEL_ADMIN;
    }

    public function Link($action = null): string
    {
        return Controller::join_links(Director::baseURL(), static::config()->get('url_segment'), $action);
    }

    /**
     * Member signed in with e-mail + password who holds at least one administration permission.
     */
    public function currentWorker(): ?Member
    {
        if (!$this->adminResolved) {
            $member = Security::getCurrentUser();
            $this->admin = $member && CareHomePermissions::hasAnyAdminArea($member) ? $member : null;
            $this->adminResolved = true;
        }

        return $this->admin;
    }

    /** Logout here ends the whole session (CMS included), so the header shows it. */
    public function IsCmsSession(): bool
    {
        return false;
    }

    /* ------------------------------------------------------------- auth */

    public function index(HTTPRequest $request): HTTPResponse|DBHTMLText
    {
        $gate = $this->gate($request);
        if ($gate !== null) {
            return $gate;
        }

        $tiles = ArrayList::create();
        foreach ($this->visibleSections() as $key => $section) {
            $tiles->push(ArrayData::create([
                'Key' => $key,
                'Title' => $section->title(),
                'Description' => $section->description(),
                'Icon' => $section->icon(),
                'Link' => $section->link(),
            ]));
        }

        return $this->renderPage('YouWillLikeIT\\CareHome\\Portal\\Admin\\Page', [
            'Title' => _t(__CLASS__ . '.TITLE', 'Administracija'),
            'Body' => $this->customise(['Tiles' => $tiles])
                ->renderWith('YouWillLikeIT\\CareHome\\Portal\\Admin\\Dashboard'),
        ]);
    }

    public function login(HTTPRequest $request): HTTPResponse
    {
        $this->requirePostToken($request, $this->Link());
        $back = (string) $request->postVar('BackURL');

        /** @var MemberAuthenticator $authenticator */
        $authenticator = Injector::inst()->get(MemberAuthenticator::class);
        $result = ValidationResult::create();
        $member = $authenticator->authenticate([
            'Email' => (string) $request->postVar('Email'),
            'Password' => (string) $request->postVar('Password'),
        ], $request, $result);

        if (!$member || !$result->isValid()) {
            AuditLogger::singleton()->logEvent(
                AuditLogEntry::ACTION_LOGIN_FAILED,
                _t(__CLASS__ . '.AUDIT_FAILED', 'Neuspjela prijava (uprava)'),
                $member,
                ['email' => mb_substr((string) $request->postVar('Email'), 0, 100)]
            );
            $messages = array_column($result->getMessages(), 'message');
            $this->addFlash('error', $messages ? implode(' ', $messages) : _t(__CLASS__ . '.WRONG', 'Pogrešan e-mail ili lozinka.'));
            $request->getSession()->set(self::LAST_EMAIL_KEY, mb_substr((string) $request->postVar('Email'), 0, 254));

            return $this->redirect($this->Link() . ($this->isLocalAdminUrl($back) ? '?BackURL=' . rawurlencode($back) : ''));
        }

        if (!CareHomePermissions::hasAnyAdminArea($member)) {
            $this->addFlash('error', _t(__CLASS__ . '.NO_RIGHTS', 'Ovaj nalog nema administrativna prava. Radnici se prijavljuju PIN-om na portalu.'));

            return $this->redirect($this->Link());
        }

        Injector::inst()->get(IdentityStore::class)->logIn($member, false, $request);
        $request->getSession()->clear(self::LAST_EMAIL_KEY);
        AuditLogger::singleton()->logEvent(
            AuditLogEntry::ACTION_LOGIN,
            _t(__CLASS__ . '.AUDIT_LOGIN', 'Prijava (uprava)'),
            $member
        );

        return $this->redirect($this->isLocalAdminUrl($back) ? $back : $this->Link());
    }

    public function logout(HTTPRequest $request): HTTPResponse
    {
        $this->requirePostToken($request, $this->Link());
        $member = Security::getCurrentUser();
        if ($member) {
            AuditLogger::singleton()->logEvent(AuditLogEntry::ACTION_LOGOUT, _t(__CLASS__ . '.AUDIT_LOGOUT', 'Odjava (uprava)'), $member);
        }
        Injector::inst()->get(IdentityStore::class)->logOut($request);

        return $this->redirect($this->Link());
    }

    /* --------------------------------------------------------- sections */

    public function section(HTTPRequest $request): HTTPResponse|DBHTMLText
    {
        $gate = $this->gate($request);
        if ($gate !== null) {
            return $gate;
        }

        $key = (string) $request->param('Section');
        $section = $this->sections()[$key] ?? null;
        if (!$section) {
            return $this->notFound();
        }
        if (!CareHomePermissions::check($section->permission(), $this->currentWorker())) {
            return $this->notice(403, _t(__CLASS__ . '.FORBIDDEN', 'Nemate pravo pristupa ovom dijelu.'));
        }

        $this->currentSection = $section;
        $id = $request->param('ID');

        try {
            return $section->handle(
                $request,
                (string) $request->param('SectionAction'),
                is_numeric($id) ? (int) $id : null,
                $request->param('OtherID') !== null ? (string) $request->param('OtherID') : null
            );
        } catch (HTTPResponse_Exception $e) {
            return $e->getResponse();
        }
    }

    /**
     * Null = may continue. Otherwise the e-mail/password login page or a notice.
     */
    private function gate(HTTPRequest $request): HTTPResponse|DBHTMLText|null
    {
        if ($this->currentWorker()) {
            return null;
        }

        $signedIn = Security::getCurrentUser();
        $back = $request->getVar('BackURL');
        if (!is_string($back) || !$this->isLocalAdminUrl($back)) {
            $url = (string) $request->getURL(true);
            $back = $url !== '' && $url !== trim((string) static::config()->get('url_segment'), '/')
                ? Director::baseURL() . ltrim($url, '/')
                : '';
        }

        return $this->renderPage('YouWillLikeIT\\CareHome\\Portal\\Admin\\Login', [
            'Title' => _t(__CLASS__ . '.LOGIN_TITLE', 'Uprava – prijava'),
            'LoginAction' => $this->Link('login'),
            'BackURL' => $back,
            'LastEmail' => (string) $request->getSession()->get(self::LAST_EMAIL_KEY),
            // signed in (e.g. CMS) but without any administration permission
            'SignedInWithoutRights' => $signedIn !== null,
            'SignedInName' => $signedIn?->getName(),
            'WorkerLink' => AreaLinks::forCode(CareHomePermissions::PORTAL),
        ]);
    }

    /** @return array<string,AdminSection> */
    public function sections(): array
    {
        if ($this->sectionInstances === null) {
            $this->sectionInstances = [];
            foreach ((array) static::config()->get('sections') as $key => $class) {
                if (is_string($class) && is_subclass_of($class, AdminSection::class)) {
                    $this->sectionInstances[(string) $key] = new $class($this, (string) $key);
                }
            }
        }

        return $this->sectionInstances;
    }

    /** @return array<string,AdminSection> */
    public function visibleSections(): array
    {
        $member = $this->currentWorker();

        return array_filter(
            $this->sections(),
            static fn (AdminSection $section): bool => $member !== null && CareHomePermissions::check($section->permission(), $member)
        );
    }

    /* ---------------------------------------------- rendering helpers */

    /**
     * @param array<string,mixed> $data
     */
    public function renderAdmin(AdminSection $section, string $body, array $data, ?string $title): DBHTMLText
    {
        return $this->renderPage('YouWillLikeIT\\CareHome\\Portal\\Admin\\Page', [
            'Title' => $title ?? $section->title(),
            'SectionTitle' => $section->title(),
            'SectionLink' => $section->link(),
            'Body' => $this->customise($data + ['Section' => ArrayData::create([
                'Title' => $section->title(),
                'Link' => $section->link(),
            ])])->renderWith('YouWillLikeIT\\CareHome\\Portal\\Admin\\' . $body),
        ]);
    }

    /** Admin sub-navigation for the page layout. */
    public function AdminNav(): ArrayList
    {
        $list = ArrayList::create();
        foreach ($this->visibleSections() as $key => $section) {
            $list->push(ArrayData::create([
                'Title' => $section->title(),
                'Link' => $section->link(),
                'Active' => $this->currentSection === $section,
            ]));
        }

        return $list;
    }

    public function WideLayout(): bool
    {
        return true;
    }

    public function AdminHomeLink(): string
    {
        return $this->Link();
    }

    public function WorkerPortalLink(): ?string
    {
        $member = $this->currentWorker();

        return $member && CareHomePermissions::check(CareHomePermissions::PORTAL, $member)
            ? AreaLinks::forCode(CareHomePermissions::PORTAL)
            : null;
    }

    public function notFound(): HTTPResponse
    {
        return $this->noticeResponse(404, _t(__CLASS__ . '.NOT_FOUND', 'Stranica ili zapis nije pronađen.'));
    }

    private function notice(int $status, string $message): HTTPResponse
    {
        return $this->noticeResponse($status, $message);
    }

    private function noticeResponse(int $status, string $message): HTTPResponse
    {
        $body = $this->renderPage('YouWillLikeIT\\CareHome\\Portal\\Admin\\Page', [
            'Title' => $message,
            'Body' => DBField::create_field('HTMLFragment', sprintf(
                '<div class="ch-card p-6 text-center"><p class="text-lg font-semibold">%s</p></div>',
                htmlspecialchars($message)
            )),
        ]);

        return HTTPResponse::create((string) $body, $status);
    }

    public function requirePostToken(HTTPRequest $request, string $backUrl): void
    {
        $this->assertPostWithToken($request, $backUrl);
    }

    public function addFlash(string $type, string $message): void
    {
        $this->flash($type, $message);
    }

    /** Only paths inside this site (used for BackURL after login, also from report/QR pages). */
    public function isLocalAdminUrl(string $url): bool
    {
        $base = Director::baseURL();

        // only site-relative paths: no scheme/host, no protocol-relative or backslash tricks
        return $url !== ''
            && str_starts_with($url, $base)
            && !preg_match('#//|\\\\|[\r\n]#', substr($url, 1));
    }
}
