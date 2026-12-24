<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal;

use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Control\Middleware\HTTPCacheControlMiddleware;
use SilverStripe\i18n\i18n;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use SilverStripe\Security\SecurityToken;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;
use YouWillLikeIT\CareHome\Security\PortalAuthenticator;
use YouWillLikeIT\CareHome\Service\AuditContext;
use YouWillLikeIT\CareHome\View\ViteAssets;

/**
 * Shared plumbing for PIN-based front-ends (/portal, /kuhinja):
 * session auth, CSRF, flash messages, security headers, no caching of health data.
 */
abstract class AbstractPortalController extends Controller
{
    private const string FLASH_KEY = 'CareHomePortalFlash';

    private ?Member $worker = null;

    private bool $workerResolved = false;

    abstract protected function permissionCode(): string;

    abstract protected function auditChannel(): string;

    protected function init(): void
    {
        parent::init();

        HTTPCacheControlMiddleware::singleton()->disableCache(true);

        $response = $this->getResponse();
        $response->addHeader('X-Frame-Options', 'DENY');
        $response->addHeader('X-Content-Type-Options', 'nosniff');
        $response->addHeader('Referrer-Policy', 'same-origin');
        $response->addHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');

        $context = AuditContext::singleton()->setChannel($this->auditChannel());
        if ($worker = $this->currentWorker()) {
            $context->setActor($worker);
        }
    }

    /**
     * PIN-signed-in worker, or a member signed in with e-mail + password (CMS / /uprava) who holds
     * this area's permission, e.g. an administrator checking the portal on a desktop.
     */
    public function currentWorker(): ?Member
    {
        if (!$this->workerResolved) {
            $cmsUser = Security::getCurrentUser();
            $this->worker = $cmsUser && CareHomePermissions::check($this->permissionCode(), $cmsUser)
                ? $cmsUser
                : PortalAuthenticator::singleton()->currentWorker($this->getRequest(), $this->permissionCode());
            $this->workerResolved = true;
        }

        return $this->worker;
    }

    /** Signed in through the CMS session (logout happens there, not via the PIN logout). */
    public function IsCmsSession(): bool
    {
        $cmsUser = Security::getCurrentUser();

        return $cmsUser !== null && CareHomePermissions::check($this->permissionCode(), $cmsUser);
    }

    public function AdminLoginLink(): string
    {
        return Admin\AdminPortalController::singleton()->Link();
    }

    protected function requireWorker(): Member|HTTPResponse
    {
        $worker = $this->currentWorker();
        if ($worker) {
            return $worker;
        }
        if ($this->getRequest()->isAjax()) {
            return $this->getResponse()->setStatusCode(401)->setBody('');
        }

        return $this->redirect($this->Link());
    }

    /**
     * @throws HTTPResponse_Exception on invalid token
     */
    protected function assertPostWithToken(HTTPRequest $request, string $backUrl): void
    {
        if (!$request->isPOST()) {
            // e.g. browser refresh on a form target: just go back
            throw new HTTPResponse_Exception($this->redirect($backUrl));
        }
        if (!SecurityToken::inst()->checkRequest($request)) {
            $this->flash('error', _t(__CLASS__ . '.TOKEN', 'Sesija je istekla, pokušajte ponovo.'));
            throw new HTTPResponse_Exception($this->redirect($backUrl));
        }
    }

    protected function flash(string $type, string $message): void
    {
        $this->getRequest()->getSession()->set(self::FLASH_KEY, ['type' => $type, 'message' => $message]);
    }

    public function FlashMessage(): ?ArrayData
    {
        $session = $this->getRequest()->getSession();
        $flash = $session->get(self::FLASH_KEY);
        if (!is_array($flash)) {
            return null;
        }
        $session->clear(self::FLASH_KEY);

        return ArrayData::create($flash);
    }

    public function ViteTags(): DBHTMLText
    {
        return ViteAssets::singleton()->tags();
    }

    public function SecurityTokenName(): string
    {
        return SecurityToken::inst()->getName();
    }

    public function SecurityTokenValue(): string
    {
        return SecurityToken::inst()->getValue();
    }

    public function ContentLocale(): string
    {
        return (string) i18n::convert_rfc1766(i18n::get_locale());
    }

    public function Worker(): ?Member
    {
        return $this->currentWorker();
    }

    /**
     * Extra header links contributed by add-on modules (e.g. "Moj raspored").
     * Extension hook: updatePortalNavLinks(ArrayList $links) – push ArrayData{Title, Link, Badge?}.
     */
    public function PortalNavLinks(): ArrayList
    {
        $links = ArrayList::create();
        $worker = $this->currentWorker();
        if ($worker && !$this instanceof Admin\AdminPortalController && CareHomePermissions::hasAnyAdminArea($worker)) {
            $links->push(ArrayData::create([
                'Title' => _t(__CLASS__ . '.ADMIN', 'Administracija'),
                'Link' => Admin\AdminPortalController::singleton()->Link(),
            ]));
        }
        $this->extend('updatePortalNavLinks', $links);

        return $links;
    }

    /**
     * Named template slot filled by add-on modules.
     * Extension hook: updatePortalSlot(string $slot, array &$parts) – append HTML fragments.
     */
    public function PortalSlot(string $slot): DBField
    {
        $parts = [];
        $this->extend('updatePortalSlot', $slot, $parts);

        return DBField::create_field('HTMLFragment', implode("\n", array_map('strval', $parts)));
    }

    /**
     * @param array<string,mixed> $data
     */
    protected function renderPage(string $template, array $data = []): DBHTMLText
    {
        return $this->customise($data)->renderWith($template);
    }
}
