<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal\Admin;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Member;
use YouWillLikeIT\CareHome\Service\Clock;

/**
 * One area of the frontend administration (residents, facility, ...).
 * Routed as /portal/admin/{key}/{action}/{id}/{other}. Only methods listed in allowedActions()
 * are reachable; POST-only actions must call requirePost().
 */
abstract class AdminSection
{
    public function __construct(
        protected readonly AdminPortalController $controller,
        protected readonly string $key,
    ) {
    }

    /** Permission code needed for the whole section. */
    abstract public function permission(): string;

    abstract public function title(): string;

    public function description(): string
    {
        return '';
    }

    /** Icon path data (24×24 stroke icon) for the dashboard tile. */
    public function icon(): string
    {
        return 'M4 6h16M4 12h16M4 18h16';
    }

    /** @return list<string> */
    abstract public function allowedActions(): array;

    public function handle(HTTPRequest $request, string $action, ?int $id, ?string $other): HTTPResponse|DBHTMLText
    {
        $action = $action === '' ? 'index' : $action;
        if (!in_array($action, $this->allowedActions(), true) || !method_exists($this, $action)) {
            return $this->controller->notFound();
        }

        return $this->{$action}($request, $id, $other);
    }

    public function link(?string $action = null, int|string|null $id = null, ?string $other = null): string
    {
        return $this->controller->Link(implode('/', array_filter(
            [$this->key, $action, $id === null ? null : (string) $id, $other],
            static fn (?string $part): bool => $part !== null && $part !== ''
        )));
    }

    protected function worker(): Member
    {
        return $this->controller->currentWorker();
    }

    protected function clock(): Clock
    {
        return Clock::singleton();
    }

    /**
     * @param array<string,mixed> $data
     */
    protected function render(string $body, array $data = [], ?string $title = null): DBHTMLText
    {
        return $this->controller->renderAdmin($this, $body, $data, $title);
    }

    protected function requirePost(HTTPRequest $request, string $backUrl): void
    {
        $this->controller->requirePostToken($request, $backUrl);
    }

    protected function redirect(string $url, ?string $flash = null, string $type = 'success'): HTTPResponse
    {
        if ($flash !== null) {
            $this->controller->addFlash($type, $flash);
        }

        return $this->controller->redirect($url);
    }

    /**
     * Writes a record; on validation failure the errors go into the form and false is returned.
     */
    protected function tryWrite(DataObject $record, FormSpec $form): bool
    {
        if ($form->hasErrors()) {
            return false;
        }
        try {
            $record->write();

            return true;
        } catch (ValidationException $e) {
            $form->absorb($e);

            return false;
        }
    }

    /**
     * @template T of DataObject
     * @param class-string<T> $class
     * @return T
     */
    protected function findOr404(string $class, ?int $id): DataObject
    {
        $record = $id ? DataObject::get($class)->byID($id) : null;
        if (!$record) {
            throw new \SilverStripe\Control\HTTPResponse_Exception($this->controller->notFound());
        }

        return $record;
    }
}
