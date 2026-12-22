<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal\Admin;

use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Member;
use YouWillLikeIT\CareHome\Control\Portal\AbstractPortalController;
use YouWillLikeIT\CareHome\Control\Portal\AreaLinks;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;
use YouWillLikeIT\CareHome\Security\PortalAuthenticator;
use YouWillLikeIT\CareHome\Service\AuditContext;

/**
 * Frontend administration: /portal/admin.
 *
 * Access = PIN login + password step-up (once, lapses after inactivity) + per-section permission:
 * CAREHOME_ADMIN (residents, facility, menu, templates, users), CAREHOME_REPORTS (reports),
 * CAREHOME_AUDIT (audit log). Sections are configurable, so add-on modules can register their own.
 */
class AdminPortalController extends AbstractPortalController
{
    private static string $url_segment = 'portal/admin';

    private static array $allowed_actions = [
        'index',
        'login',
        'logout',
        'elevate',
        'lock',
        'section',
    ];

    private static array $url_handlers = [
        'login' => 'login',
        'logout' => 'logout',
        'elevate' => 'elevate',
        'lock' => 'lock',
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
        return AuditContext::CHANNEL_PORTAL;
    }

    public function Link($action = null): string
    {
        return Controller::join_links(Director::baseURL(), static::config()->get('url_segment'), $action);
    }

    /**
     * PIN-signed-in member with at least one administration permission.
     */
    public function currentWorker(): ?Member
    {
        if (!$this->adminResolved) {
            $this->admin = PortalAuthenticator::singleton()->currentAdmin($this->getRequest());
            $this->adminResolved = true;
        }

        return $this->admin;
    }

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
        $result = PortalAuthenticator::singleton()->attempt(
            $request,
            (string) $request->postVar('pin'),
            AreaLinks::codesStartingWith(CareHomePermissions::ADMIN)
        );
        if ($result['error']) {
            $this->addFlash('error', $result['error']);

            return $this->redirect($this->Link());
        }

        return $this->redirect(AreaLinks::forCode($result['area']));
    }

    public function logout(HTTPRequest $request): HTTPResponse
    {
        $this->requirePostToken($request, $this->Link());
        PortalAuthenticator::singleton()->logout($request, $this->currentWorker(), $this->permissionCode());

        return $this->redirect($this->Link());
    }

    public function elevate(HTTPRequest $request): HTTPResponse
    {
        $this->requirePostToken($request, $this->Link());
        $member = $this->currentWorker();
        if (!$member) {
            return $this->redirect($this->Link());
        }
        $error = PortalAuthenticator::singleton()->elevate($request, $member, (string) $request->postVar('password'));
        if ($error !== null) {
            $this->addFlash('error', $error);

            return $this->redirect($this->Link());
        }

        $back = (string) $request->postVar('back');

        return $this->redirect($this->isLocalAdminUrl($back) ? $back : $this->Link());
    }

    /** Ends the password step-up but keeps the PIN session (back to the worker portal). */
    public function lock(HTTPRequest $request): HTTPResponse
    {
        $this->requirePostToken($request, $this->Link());
        PortalAuthenticator::singleton()->dropElevation($request);

        return $this->redirect(AreaLinks::forCode(CareHomePermissions::PORTAL));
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
     * Null = may continue. Otherwise the login page, the password step-up page or a redirect.
     */
    private function gate(HTTPRequest $request): HTTPResponse|DBHTMLText|null
    {
        $member = $this->currentWorker();
        if (!$member) {
            return $this->renderPage('YouWillLikeIT\\CareHome\\Portal\\Login', [
                'Title' => _t(__CLASS__ . '.LOGIN_TITLE', 'Administracija – prijava'),
                'LoginAction' => $this->Link('login'),
            ]);
        }
        if (!PortalAuthenticator::singleton()->isElevated($request, $member)) {
            return $this->renderPage('YouWillLikeIT\\CareHome\\Portal\\Admin\\Elevate', [
                'Title' => _t(__CLASS__ . '.ELEVATE_TITLE', 'Potvrda lozinkom'),
                'ElevateAction' => $this->Link('elevate'),
                'Back' => $request->getURL(true) ? Director::baseURL() . ltrim($request->getURL(true), '/') : '',
            ]);
        }

        return null;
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
        return CareHomePermissions::check(CareHomePermissions::PORTAL, $this->currentWorker())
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

    private function isLocalAdminUrl(string $url): bool
    {
        $base = $this->Link();

        // only paths inside the admin area: no scheme/host tricks, no protocol-relative or backslash paths
        return $url !== ''
            && str_starts_with($url, $base)
            && !preg_match('#//|\\\\|[\r\n]#', substr($url, 1));
    }
}
