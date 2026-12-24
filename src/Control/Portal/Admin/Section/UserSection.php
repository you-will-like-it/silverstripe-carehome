<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal\Admin\Section;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use YouWillLikeIT\CareHome\Control\Portal\Admin\AdminSection;
use YouWillLikeIT\CareHome\Control\Portal\Admin\FormSpec;
use YouWillLikeIT\CareHome\Extension\MemberCareExtension;
use YouWillLikeIT\CareHome\Model\Facility\FacilityZone;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;
use YouWillLikeIT\CareHome\Security\PinHasher;

/**
 * Care home staff: role (= module group), PIN, password, zones, PIN login on/off.
 *
 * Privilege guard: members holding the core ADMIN permission (superadmins) and members in any
 * non-module group with CMS rights are listed read-only unless the acting user is a superadmin.
 * Roles map only to the module's own groups, so no other permission can be granted from here.
 */
class UserSection extends AdminSection
{
    public function permission(): string
    {
        return CareHomePermissions::ADMIN;
    }

    public function title(): string
    {
        return _t(__CLASS__ . '.TITLE', 'Radnici');
    }

    public function description(): string
    {
        return _t(__CLASS__ . '.DESC', 'Uloge, PIN-ovi, lozinke i dodijeljene zone.');
    }

    public function icon(): string
    {
        return 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm14 10v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75';
    }

    public function allowedActions(): array
    {
        return ['index', 'edit', 'save'];
    }

    protected function index(HTTPRequest $request): DBHTMLText
    {
        $moduleGroupIds = $this->moduleGroupIds();
        $staff = Member::get()->filterAny([
            'WorkerRole' => array_keys(MemberCareExtension::roleGroups()),
            'Groups.ID' => $moduleGroupIds ?: [0],
        ])->sort(['Surname' => 'ASC', 'FirstName' => 'ASC']);

        $rows = ArrayList::create();
        $seen = [];
        foreach ($staff as $member) {
            if (isset($seen[$member->ID])) {
                continue; // filterAny over a many_many join can repeat rows
            }
            $seen[$member->ID] = true;
            $rows->push(ArrayData::create([
                'Member' => $member,
                'RoleLabel' => MemberCareExtension::roleOptions()[(string) $member->WorkerRole] ?? '—',
                'Areas' => $this->areaLabels($member),
                'Zones' => implode(', ', array_map(
                    static fn (FacilityZone $zone): string => $zone->getBreadcrumb(),
                    iterator_to_array($member->AssignedZones(), false)
                )),
                'HasPin' => (bool) $member->WorkerPinLookup,
                'Enabled' => (bool) $member->PortalEnabled,
                'Editable' => $this->canManage($member),
                'EditLink' => $this->link('edit', (int) $member->ID),
            ]));
        }

        return $this->render('UserList', [
            'Rows' => $rows,
            'NewLink' => $this->link('edit'),
        ]);
    }

    protected function edit(HTTPRequest $request, ?int $id): HTTPResponse|DBHTMLText
    {
        /** @var Member $member */
        $member = $id ? $this->findOr404(Member::class, $id) : Member::create();
        if ($member->isInDB() && !$this->canManage($member)) {
            return $this->redirect($this->link(), _t(__CLASS__ . '.PROTECTED', 'Ovaj nalog može uređivati samo superadministrator (CMS).'), 'error');
        }
        $values = $member->isInDB()
            ? [
                'FirstName' => $member->FirstName,
                'Surname' => $member->Surname,
                'Email' => $member->Email,
                'WorkerRole' => $member->WorkerRole ?: MemberCareExtension::ROLE_NONE,
                'PortalEnabled' => (bool) $member->PortalEnabled,
                'AssignedZones' => array_map('strval', $member->AssignedZones()->column('ID')),
            ]
            : ['WorkerRole' => MemberCareExtension::ROLE_CAREWORKER, 'PortalEnabled' => true];

        return $this->renderForm($member, $this->form($member)->fill($values));
    }

    protected function save(HTTPRequest $request, ?int $id): HTTPResponse|DBHTMLText
    {
        /** @var Member $member */
        $member = $id ? $this->findOr404(Member::class, $id) : Member::create();
        $this->requirePost($request, $this->link('edit', $id));
        if ($member->isInDB() && !$this->canManage($member)) {
            return $this->redirect($this->link(), _t(__CLASS__ . '.PROTECTED', 'Ovaj nalog može uređivati samo superadministrator (CMS).'), 'error');
        }

        $form = $this->form($member);
        $data = $form->read($request);
        $self = (int) $member->ID === (int) $this->worker()->ID;

        // never lock yourself out of the administration
        if ($self && ($data['WorkerRole'] ?? null) !== MemberCareExtension::ROLE_ADMIN
            && $member->WorkerRole === MemberCareExtension::ROLE_ADMIN
            && !CareHomePermissions::isSuperAdmin($member)
        ) {
            $form->addError('WorkerRole', _t(__CLASS__ . '.SELF_ROLE', 'Ne možete sebi oduzeti ulogu administratora.'));
        }
        $isAdminRole = ($data['WorkerRole'] ?? null) === MemberCareExtension::ROLE_ADMIN;
        if ($isAdminRole && trim((string) ($data['Email'] ?? '')) === '') {
            $form->addError('Email', _t(__CLASS__ . '.ADMIN_NEEDS_EMAIL', 'Administrator se prijavljuje e-mailom: e-mail je obavezan.'));
        }
        $password = (string) ($data['NewPassword'] ?? '');
        if ($password !== '' && $password !== (string) ($data['NewPasswordConfirm'] ?? '')) {
            $form->addError('NewPasswordConfirm', _t(__CLASS__ . '.PASSWORD_MISMATCH', 'Lozinke se ne podudaraju.'));
        }
        $becomesAdmin = $isAdminRole && $member->WorkerRole !== MemberCareExtension::ROLE_ADMIN;
        if ($isAdminRole && $password === '' && (!$member->isInDB() || $becomesAdmin)) {
            $form->addError('NewPassword', _t(__CLASS__ . '.ADMIN_NEEDS_PASSWORD', 'Administrator treba lozinku za prijavu na /uprava.'));
        }

        $member->FirstName = $data['FirstName'];
        $member->Surname = $data['Surname'] ?: null;
        $member->Email = $data['Email'] ?: null;
        $member->WorkerRole = $data['WorkerRole'] ?? MemberCareExtension::ROLE_NONE;
        $member->PortalEnabled = (bool) $data['PortalEnabled'];
        // handled by MemberCareExtension (validation: format, trivial, unique; HMAC on write)
        $member->setField('NewWorkerPin', $data['NewWorkerPin'] ?? '');
        $member->setField('RemoveWorkerPin', !empty($data['RemoveWorkerPin']));

        if (!$form->hasErrors()) {
            try {
                DB::get_conn()->withTransaction(function () use ($member, $data, $password): void {
                    $member->write();
                    $member->AssignedZones()->setByIDList(array_map('intval', $data['AssignedZones'] ?? []));
                    if ($password !== '') {
                        $result = $member->changePassword($password);
                        if (!$result->isValid()) {
                            throw new ValidationException($result);
                        }
                    }
                }, null, false, false);

                return $this->redirect($this->link(), _t(__CLASS__ . '.SAVED', 'Radnik {name} je sačuvan.', ['name' => $member->getName()]));
            } catch (ValidationException $e) {
                $form->absorb($e);
                // password validator messages carry no field name
                foreach ($e->getResult()->getMessages() as $message) {
                    if (($message['fieldName'] ?? '') === '' && $password !== '') {
                        $form->addError('NewPassword', (string) $message['message']);
                    }
                }
            }
        }

        return $this->renderForm($member, $form);
    }

    private function form(Member $member): FormSpec
    {
        $zones = [];
        foreach (FacilityZone::get() as $zone) {
            $zones[(int) $zone->ID] = $zone->getBreadcrumb();
        }
        asort($zones, SORT_NATURAL | SORT_FLAG_CASE);
        $hasPin = (bool) $member->WorkerPinLookup;

        $form = (new FormSpec(
            $this->link('save', $member->isInDB() ? (int) $member->ID : null),
            _t(__CLASS__ . '.SAVE', 'Sačuvaj'),
            $this->link()
        ))
            ->heading(_t(__CLASS__ . '.H_PERSON', 'Osoba'))
            ->add('FirstName', _t(__CLASS__ . '.FIRSTNAME', 'Ime'), 'text', ['required' => true])
            ->add('Surname', _t(__CLASS__ . '.SURNAME', 'Prezime'))
            ->add('Email', _t(__CLASS__ . '.EMAIL', 'E-mail'), 'email', [
                'description' => _t(__CLASS__ . '.EMAIL_DESC', 'Obavezno za administratore (prijava na /uprava); opcionalno za njegovatelje i kuhinju.'),
            ])
            ->heading(_t(__CLASS__ . '.H_ACCESS', 'Pristup'))
            ->add('WorkerRole', _t(__CLASS__ . '.ROLE', 'Uloga'), 'select', [
                'options' => MemberCareExtension::roleOptions(),
                'required' => true,
                'description' => _t(__CLASS__ . '.ROLE_DESC', 'Njegovatelj → portal (PIN), kuhinja → kuhinja (PIN), administrator → uprava (e-mail + lozinka).'),
            ])
            ->add('PortalEnabled', _t(__CLASS__ . '.PORTAL_ENABLED', 'PIN prijava dozvoljena'), 'checkbox', [
                'description' => _t(__CLASS__ . '.PORTAL_ENABLED_DESC', 'Samo za njegovatelje i kuhinju.'),
            ])
            ->add('NewWorkerPin', $hasPin ? _t(__CLASS__ . '.NEW_PIN', 'Novi PIN') : _t(__CLASS__ . '.PIN', 'PIN'), 'password', [
                'attrs' => ['inputmode' => 'numeric', 'autocomplete' => 'new-password'],
                'description' => ($hasPin
                    ? _t(__CLASS__ . '.PIN_SET', 'PIN je postavljen. Prazno = bez promjene. 4–6 cifara, jedinstven.')
                    : _t(__CLASS__ . '.PIN_NOT_SET', 'PIN nije postavljen. 4–6 cifara, jedinstven po radniku.'))
                    . ' ' . _t(__CLASS__ . '.PIN_WORKERS', 'Administratori nemaju PIN.'),
            ]);
        if ($hasPin) {
            $form->add('RemoveWorkerPin', _t(__CLASS__ . '.REMOVE_PIN', 'Ukloni PIN'), 'checkbox');
        }
        if (!PinHasher::singleton()->isConfigured()) {
            $form->addError('NewWorkerPin', _t(__CLASS__ . '.NO_PEPPER', 'Server nije konfigurisan: CAREHOME_PIN_PEPPER nedostaje u .env.'));
        }

        return $form
            ->add('NewPassword', _t(__CLASS__ . '.PASSWORD', 'Lozinka (uprava i CMS)'), 'password', [
                'attrs' => ['autocomplete' => 'new-password'],
                'description' => _t(__CLASS__ . '.PASSWORD_DESC', 'Potrebna administratorima. Prazno = bez promjene.'),
            ])
            ->add('NewPasswordConfirm', _t(__CLASS__ . '.PASSWORD_CONFIRM', 'Ponovite lozinku'), 'password', ['attrs' => ['autocomplete' => 'new-password']])
            ->heading(_t(__CLASS__ . '.H_ZONES', 'Zone'))
            ->add('AssignedZones', _t(__CLASS__ . '.ZONES', 'Dodijeljene zone'), 'checkboxes', [
                'options' => $zones,
                'description' => _t(__CLASS__ . '.ZONES_DESC', 'Radnik vidi štićenike u ovim zonama i svim podzonama. Administrator vidi sve.'),
            ]);
    }

    private function renderForm(Member $member, FormSpec $form): DBHTMLText
    {
        $title = $member->isInDB() ? $member->getName() : _t(__CLASS__ . '.NEW', 'Novi radnik');

        return $this->render('Form', [
            'Heading' => $title,
            'Subheading' => $member->isInDB() ? $this->areaLabels($member) : null,
            'Form' => $form->toTemplate(),
            'BackLink' => $this->link(),
        ], $title);
    }

    /**
     * A CareHome admin may manage staff, but not superadmins or members with other CMS rights.
     */
    private function canManage(Member $member): bool
    {
        if (CareHomePermissions::isSuperAdmin($this->worker())) {
            return true;
        }
        if (CareHomePermissions::isSuperAdmin($member)) {
            return false;
        }
        $moduleGroupIds = $this->moduleGroupIds();
        foreach ($member->Groups() as $group) {
            if (in_array((int) $group->ID, $moduleGroupIds, true)) {
                continue;
            }
            // any foreign group carrying CMS or other permissions makes the account protected
            if (Permission::get()->filter('GroupID', (int) $group->ID)->exists()) {
                return false;
            }
        }

        return true;
    }

    /** @return list<int> */
    private function moduleGroupIds(): array
    {
        return array_map('intval', Group::get()->filter('Code', array_values(MemberCareExtension::roleGroups()))->column('ID'));
    }

    private function areaLabels(Member $member): string
    {
        $labels = [
            CareHomePermissions::PORTAL => _t(__CLASS__ . '.A_PORTAL', 'Portal'),
            CareHomePermissions::KITCHEN => _t(__CLASS__ . '.A_KITCHEN', 'Kuhinja'),
            CareHomePermissions::ADMIN => _t(__CLASS__ . '.A_ADMIN', 'Administracija'),
            CareHomePermissions::REPORTS => _t(__CLASS__ . '.A_REPORTS', 'Izvještaji'),
            CareHomePermissions::AUDIT => _t(__CLASS__ . '.A_AUDIT', 'Audit'),
        ];
        $areas = [];
        foreach ($labels as $code => $label) {
            if (CareHomePermissions::check($code, $member)) {
                $areas[] = $label;
            }
        }

        return $areas ? implode(' · ', $areas) : _t(__CLASS__ . '.NO_ACCESS', 'bez pristupa');
    }
}
