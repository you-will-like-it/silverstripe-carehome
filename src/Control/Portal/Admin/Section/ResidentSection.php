<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal\Admin\Section;

use SilverStripe\Assets\Image;
use SilverStripe\Assets\Upload;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Model\List\PaginatedList;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBHTMLText;
use YouWillLikeIT\CareHome\Control\Admin\MedicalReportController;
use YouWillLikeIT\CareHome\Control\Portal\Admin\AdminSection;
use YouWillLikeIT\CareHome\Control\Portal\Admin\FormSpec;
use YouWillLikeIT\CareHome\Model\Patient\DietaryTag;
use YouWillLikeIT\CareHome\Model\Patient\Patient;
use YouWillLikeIT\CareHome\Model\Task\DaysOfWeek;
use YouWillLikeIT\CareHome\Model\Task\GlobalTaskTemplate;
use YouWillLikeIT\CareHome\Model\Task\IndividualTaskTemplate;
use YouWillLikeIT\CareHome\Model\Task\TaskTemplate;
use YouWillLikeIT\CareHome\Model\Task\VitalParameterDefinition;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;
use YouWillLikeIT\CareHome\Service\BedAssignmentService;

/**
 * Residents: list, admission/editing (bed, status, absence, exit, photo, diet), therapy and
 * individual tasks (incl. "change from date"), global task assignment, report links.
 */
class ResidentSection extends AdminSection
{
    /** Max photo size in bytes. */
    private const int PHOTO_MAX_BYTES = 8 * 1024 * 1024;

    public function permission(): string
    {
        return CareHomePermissions::ADMIN;
    }

    public function title(): string
    {
        return _t(__CLASS__ . '.TITLE', 'Štićenici');
    }

    public function description(): string
    {
        return _t(__CLASS__ . '.DESC', 'Prijem, smještaj, status, terapija i zadaci.');
    }

    public function icon(): string
    {
        return 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM4 21a8 8 0 0 1 16 0';
    }

    public function allowedActions(): array
    {
        return ['index', 'view', 'edit', 'save', 'therapy', 'therapysave', 'therapyend', 'globals'];
    }

    /* ------------------------------------------------------------ list */

    protected function index(HTTPRequest $request): DBHTMLText
    {
        $q = trim((string) $request->getVar('q'));
        $status = (string) $request->getVar('status');
        $list = Patient::get();
        $list = match ($status) {
            'all' => $list,
            'inactive' => $list->exclude('Status', Patient::STATUS_ACTIVE),
            'absent' => $list->filter(['Status' => Patient::STATUS_ACTIVE, 'IsTemporarilyAbsent' => true]),
            default => $list->filter('Status', Patient::STATUS_ACTIVE),
        };
        if ($q !== '') {
            $list = $list->filterAny([
                'FirstName:PartialMatch' => $q,
                'LastName:PartialMatch' => $q,
                'JMBG:StartsWith' => $q,
            ]);
        }

        $rows = ArrayList::create();
        foreach ($list as $patient) {
            $rows->push(ArrayData::create([
                'Patient' => $patient,
                'Link' => $this->link('view', (int) $patient->ID),
                'EditLink' => $this->link('edit', (int) $patient->ID),
                'HasAlerts' => trim((string) $patient->MedicalAlerts) !== '',
            ]));
        }
        $paginated = PaginatedList::create($rows, $request)->setPageLength(30);

        $filters = ArrayList::create();
        foreach ([
            '' => _t(__CLASS__ . '.F_ACTIVE', 'Aktivni'),
            'absent' => _t(__CLASS__ . '.F_ABSENT', 'Odsutni'),
            'inactive' => _t(__CLASS__ . '.F_INACTIVE', 'Neaktivni'),
            'all' => _t(__CLASS__ . '.F_ALL', 'Svi'),
        ] as $value => $label) {
            $filters->push(ArrayData::create([
                'Label' => $label,
                'Link' => $this->link() . '?' . http_build_query(array_filter(['status' => $value, 'q' => $q])),
                'Active' => $status === $value,
            ]));
        }

        return $this->render('ResidentList', [
            'Rows' => $paginated,
            'Query' => $q,
            'Status' => $status,
            'Filters' => $filters,
            'NewLink' => $this->link('edit'),
            'SearchAction' => $this->link(),
        ]);
    }

    /* ------------------------------------------------------------ detail */

    protected function view(HTTPRequest $request, ?int $id): DBHTMLText
    {
        /** @var Patient $patient */
        $patient = $this->findOr404(Patient::class, $id);
        $today = $this->clock()->today()->format('Y-m-d');

        $therapy = ArrayList::create();
        foreach (IndividualTaskTemplate::get()->filter('PatientID', (int) $patient->ID)->sort(['IsActive' => 'DESC', 'ScheduledTime' => 'ASC']) as $template) {
            $ended = $template->EndDate && $template->EndDate < $today;
            $therapy->push(ArrayData::create([
                'Template' => $template,
                'Ended' => $ended || !$template->IsActive,
                'Future' => $template->StartDate && $template->StartDate > $today,
                'EditLink' => $this->link('therapy', (int) $patient->ID, (string) $template->ID),
                'EndAction' => $this->link('therapyend', (int) $patient->ID, (string) $template->ID),
            ]));
        }

        $assigned = array_map('intval', $patient->AssignedGlobalTasks()->column('ID'));
        $globals = ArrayList::create();
        foreach (GlobalTaskTemplate::get()->sort(['IsActive' => 'DESC', 'ScheduledTime' => 'ASC']) as $template) {
            $globals->push(ArrayData::create([
                'Template' => $template,
                'Checked' => in_array((int) $template->ID, $assigned, true),
            ]));
        }

        $reports = null;
        if (CareHomePermissions::check(CareHomePermissions::REPORTS, $this->worker())) {
            $reports = ArrayList::create();
            foreach ([7, 14, 30] as $days) {
                $reports->push(ArrayData::create([
                    'Label' => _t(__CLASS__ . '.REPORT_DAYS', 'Zadnjih {days} dana', ['days' => $days]),
                    'Link' => MedicalReportController::pdfLinkForDays((int) $patient->ID, $days),
                ]));
            }
        }

        return $this->render('ResidentView', [
            'Patient' => $patient,
            'EditLink' => $this->link('edit', (int) $patient->ID),
            'Therapy' => $therapy,
            'NewTherapyLink' => $this->link('therapy', (int) $patient->ID, 'new'),
            'Globals' => $globals,
            'GlobalsAction' => $this->link('globals', (int) $patient->ID),
            'Reports' => $reports,
            'ReportFormLink' => MedicalReportController::formLink((int) $patient->ID),
            'BedHistory' => $patient->BedAssignments(),
            'PhotoLink' => $patient->hasPhoto() ? \YouWillLikeIT\CareHome\Control\Portal\PortalController::singleton()->Link('photo/' . $patient->ID) : null,
            'BackLink' => $this->link(),
        ], $patient->getFullName());
    }

    /* ------------------------------------------------------------ edit */

    protected function edit(HTTPRequest $request, ?int $id): DBHTMLText
    {
        $patient = $id ? $this->findOr404(Patient::class, $id) : Patient::create();

        return $this->renderForm($patient, $this->residentForm($patient)->fill($this->residentValues($patient)));
    }

    protected function save(HTTPRequest $request, ?int $id): HTTPResponse|DBHTMLText
    {
        /** @var Patient $patient */
        $patient = $id ? $this->findOr404(Patient::class, $id) : Patient::create();
        $this->requirePost($request, $this->link('edit', $id));

        $form = $this->residentForm($patient);
        $data = $form->read($request);

        foreach ([
            'FirstName', 'LastName', 'DateOfBirth', 'JMBG', 'AdmissionDate', 'Status', 'AbsenceNote',
            'ExitDate', 'ExitReason', 'MedicalAlerts', 'DietaryRequirements', 'EmergencyContactName',
            'EmergencyContactPhone', 'EmergencyContactRelation',
        ] as $field) {
            $value = $data[$field] ?? null;
            $patient->setField($field, $value === '' ? null : $value);
        }
        $patient->IsTemporarilyAbsent = (bool) $data['IsTemporarilyAbsent'];
        $patient->BedID = (int) ($data['BedID'] ?? 0);
        $patient->AdminNotes = self::textToHtml((string) $data['AdminNotes']);

        $photo = $data['Photo'] ?? null;
        if (!$photo && !empty($data['RemovePhoto'])) {
            $patient->PhotoID = 0;
        }

        // validate before touching the asset store, so a rejected form never leaves an orphan file
        if (!$form->hasErrors()) {
            $result = $patient->validate();
            if (!$result->isValid()) {
                $form->absorb(new ValidationException($result));
            }
        }
        if (!$form->hasErrors() && $photo) {
            $image = $this->storePhoto($photo, $form);
            if ($image) {
                $patient->PhotoID = (int) $image->ID;
            }
        }

        $ok = false;
        if (!$form->hasErrors()) {
            try {
                DB::get_conn()->withTransaction(function () use ($patient, $data): void {
                    $patient->write();
                    $patient->DietaryTags()->setByIDList(array_map('intval', $data['DietaryTags'] ?? []));
                }, null, false, false);
                $ok = true;
            } catch (ValidationException $e) {
                $form->absorb($e);
            }
        }

        if (!$ok) {
            return $this->renderForm($patient, $form);
        }

        return $this->redirect(
            $this->link('view', (int) $patient->ID),
            _t(__CLASS__ . '.SAVED', 'Štićenik {name} je sačuvan.', ['name' => $patient->getFullName()])
        );
    }

    private function renderForm(Patient $patient, FormSpec $form): DBHTMLText
    {
        return $this->render('Form', [
            'Heading' => $patient->isInDB() ? $patient->getFullName() : _t(__CLASS__ . '.NEW', 'Novi štićenik'),
            'Intro' => _t(__CLASS__ . '.FORM_INTRO', 'Neaktivni status (otpust, smrt, premještaj) traži datum i razlog i automatski oslobađa krevet.'),
            'Form' => $form->toTemplate(),
            'BackLink' => $patient->isInDB() ? $this->link('view', (int) $patient->ID) : $this->link(),
        ], $patient->isInDB() ? $patient->getFullName() : _t(__CLASS__ . '.NEW', 'Novi štićenik'));
    }

    private function residentForm(Patient $patient): FormSpec
    {
        $id = $patient->isInDB() ? (int) $patient->ID : null;
        $form = new FormSpec(
            $this->link('save', $id),
            _t(__CLASS__ . '.SAVE', 'Sačuvaj'),
            $id ? $this->link('view', $id) : $this->link()
        );
        $labels = $patient->fieldLabels(false);

        $form->heading(_t(__CLASS__ . '.H_PERSON', 'Osnovni podaci'))
            ->add('FirstName', $labels['FirstName'], 'text', ['required' => true])
            ->add('LastName', $labels['LastName'], 'text', ['required' => true])
            ->add('DateOfBirth', $labels['DateOfBirth'], 'date')
            ->add('JMBG', $labels['JMBG'], 'text', ['attrs' => ['inputmode' => 'numeric', 'maxlength' => 13]])
            ->add('AdmissionDate', $labels['AdmissionDate'], 'date', ['description' => _t(__CLASS__ . '.ADMISSION_DESC', 'Prazno = danas.')])
            ->add('Photo', $labels['Photo'], 'file', [
                'accept' => 'image/jpeg,image/png,image/webp',
                'description' => _t(__CLASS__ . '.PHOTO_DESC', 'JPG, PNG ili WebP, do 8 MB. Vidljiva samo prijavljenim radnicima.'),
            ]);
        if ($patient->hasPhoto()) {
            $form->add('RemovePhoto', _t(__CLASS__ . '.REMOVE_PHOTO', 'Ukloni postojeću fotografiju'), 'checkbox');
        }

        $form->heading(_t(__CLASS__ . '.H_STAY', 'Smještaj i status'))
            ->add('BedID', $labels['Bed'], 'select', [
                'options' => BedAssignmentService::singleton()->bedOptions($patient->BedID ? (int) $patient->BedID : null),
                'empty' => _t(__CLASS__ . '.NO_BED', '— bez kreveta —'),
                'description' => _t(__CLASS__ . '.BED_DESC', 'Prikazani su samo slobodni kreveti.'),
            ])
            ->add('Status', $labels['Status'], 'select', ['options' => Patient::statusOptions(), 'required' => true])
            ->add('IsTemporarilyAbsent', $labels['IsTemporarilyAbsent'], 'checkbox', [
                'description' => _t(__CLASS__ . '.ABSENT_DESC', 'Krevet ostaje rezervisan; ne generišu se zadaci ni obroci.'),
            ])
            ->add('AbsenceNote', $labels['AbsenceNote'], 'text', ['placeholder' => _t(__CLASS__ . '.ABSENCE_PH', 'npr. u bolnici od 12.12.')])
            ->add('ExitDate', $labels['ExitDate'], 'date')
            ->add('ExitReason', $labels['ExitReason'], 'textarea', ['rows' => 2]);

        $form->heading(_t(__CLASS__ . '.H_HEALTH', 'Zdravlje i ishrana'))
            ->add('MedicalAlerts', $labels['MedicalAlerts'], 'textarea', ['rows' => 3])
            ->add('DietaryRequirements', $labels['DietaryRequirements'], 'textarea', ['rows' => 2])
            ->add('DietaryTags', $labels['DietaryTags'], 'checkboxes', ['options' => DietaryTag::get()->map('ID', 'Title')->toArray()])
            ->add('AdminNotes', $labels['AdminNotes'], 'textarea', ['rows' => 4]);

        $form->heading(_t(__CLASS__ . '.H_CONTACT', 'Hitni kontakt'))
            ->add('EmergencyContactName', $labels['EmergencyContactName'])
            ->add('EmergencyContactPhone', $labels['EmergencyContactPhone'], 'tel')
            ->add('EmergencyContactRelation', $labels['EmergencyContactRelation']);

        return $form;
    }

    /** @return array<string,mixed> */
    private function residentValues(Patient $patient): array
    {
        if (!$patient->isInDB()) {
            return ['Status' => Patient::STATUS_ACTIVE, 'AdmissionDate' => $this->clock()->today()->format('Y-m-d')];
        }

        return [
            'FirstName' => $patient->FirstName,
            'LastName' => $patient->LastName,
            'DateOfBirth' => $patient->DateOfBirth,
            'JMBG' => $patient->JMBG,
            'AdmissionDate' => $patient->AdmissionDate,
            'BedID' => $patient->BedID ?: null,
            'Status' => $patient->Status,
            'IsTemporarilyAbsent' => (bool) $patient->IsTemporarilyAbsent,
            'AbsenceNote' => $patient->AbsenceNote,
            'ExitDate' => $patient->ExitDate,
            'ExitReason' => $patient->ExitReason,
            'MedicalAlerts' => $patient->MedicalAlerts,
            'DietaryRequirements' => $patient->DietaryRequirements,
            'DietaryTags' => array_map('strval', $patient->DietaryTags()->column('ID')),
            'AdminNotes' => self::htmlToText((string) $patient->AdminNotes),
            'EmergencyContactName' => $patient->EmergencyContactName,
            'EmergencyContactPhone' => $patient->EmergencyContactPhone,
            'EmergencyContactRelation' => $patient->EmergencyContactRelation,
        ];
    }

    /**
     * @param array<string,mixed> $file one $_FILES entry
     */
    private function storePhoto(array $file, FormSpec $form): ?Image
    {
        $upload = Upload::create();
        $validator = $upload->getValidator();
        $validator->setAllowedExtensions(['jpg', 'jpeg', 'png', 'webp']);
        $validator->setAllowedMaxFileSize(self::PHOTO_MAX_BYTES);
        $image = Image::create();
        $folder = (string) Patient::config()->get('photo_folder');
        if (!$upload->loadIntoFile($file, $image, $folder) || $upload->isError()) {
            $form->addError('Photo', implode(' ', $upload->getErrors()) ?: _t(__CLASS__ . '.PHOTO_INVALID', 'Fotografija nije prihvaćena.'));

            return null;
        }

        // stays unpublished = protected asset, served only through the portal photo route
        return $image;
    }

    /* ------------------------------------------------------------ therapy */

    protected function therapy(HTTPRequest $request, ?int $id, ?string $other): DBHTMLText
    {
        /** @var Patient $patient */
        $patient = $this->findOr404(Patient::class, $id);
        $template = $this->therapyTemplate($patient, $other);
        $form = $this->therapyForm($patient, $template)->fill($this->therapyValues($template));

        return $this->renderTherapy($patient, $template, $form);
    }

    protected function therapysave(HTTPRequest $request, ?int $id, ?string $other): HTTPResponse|DBHTMLText
    {
        /** @var Patient $patient */
        $patient = $this->findOr404(Patient::class, $id);
        $template = $this->therapyTemplate($patient, $other);
        $this->requirePost($request, $this->link('therapy', $id, $other));

        $form = $this->therapyForm($patient, $template);
        $data = $form->read($request);
        $today = $this->clock()->today();
        $effective = $data['EffectiveFrom'] ?? null;

        // "change from date": the old prescription ends the day before, a new one starts on that date
        $split = $template->isInDB()
            && $effective
            && $template->StartDate
            && $template->StartDate < $effective
            && !$template->IsOneOff;

        if ($split && $effective <= $today->format('Y-m-d')) {
            $form->addError('EffectiveFrom', _t(__CLASS__ . '.EFFECTIVE_FUTURE', 'Datum promjene mora biti u budućnosti (najranije sutra).'));
        }

        $target = $split ? IndividualTaskTemplate::create() : $template;
        $target->PatientID = (int) $patient->ID;
        $this->applyTemplateData($target, $data);
        if ($split) {
            $target->StartDate = $effective;
        }

        $ok = false;
        if (!$form->hasErrors()) {
            try {
                DB::get_conn()->withTransaction(function () use ($split, $template, $target, $effective): void {
                    if ($split) {
                        $template->EndDate = (new \DateTimeImmutable($effective))->modify('-1 day')->format('Y-m-d');
                        $template->write();
                    }
                    $target->write();
                }, null, false, false);
                $ok = true;
            } catch (ValidationException $e) {
                $form->absorb($e);
            }
        }

        if (!$ok) {
            return $this->renderTherapy($patient, $template, $form);
        }

        return $this->redirect(
            $this->link('view', (int) $patient->ID) . '#therapy',
            $split
                ? _t(__CLASS__ . '.THERAPY_SPLIT', 'Promjena važi od {date}. Dosadašnja terapija završava dan ranije.', [
                    'date' => (new \DateTimeImmutable($effective))->format('d.m.Y.'),
                ])
                : _t(__CLASS__ . '.THERAPY_SAVED', 'Zadatak „{title}" je sačuvan.', ['title' => $target->Title])
        );
    }

    protected function therapyend(HTTPRequest $request, ?int $id, ?string $other): HTTPResponse
    {
        /** @var Patient $patient */
        $patient = $this->findOr404(Patient::class, $id);
        $template = $this->therapyTemplate($patient, $other);
        $back = $this->link('view', (int) $patient->ID) . '#therapy';
        $this->requirePost($request, $back);
        if (!$template->isInDB()) {
            return $this->redirect($back);
        }

        $today = $this->clock()->today()->format('Y-m-d');
        try {
            if ($template->StartDate && $template->StartDate > $today) {
                // never started: just deactivate
                $template->IsActive = false;
            } else {
                $template->EndDate = $today;
            }
            $template->write();
        } catch (ValidationException $e) {
            return $this->redirect($back, $e->getMessage(), 'error');
        }

        return $this->redirect($back, _t(__CLASS__ . '.THERAPY_ENDED', 'Zadatak „{title}" završava danas; budući termini su uklonjeni.', [
            'title' => $template->Title,
        ]));
    }

    private function therapyTemplate(Patient $patient, ?string $other): IndividualTaskTemplate
    {
        if ($other === null || $other === 'new') {
            return IndividualTaskTemplate::create();
        }
        $template = IndividualTaskTemplate::get()->filter(['ID' => (int) $other, 'PatientID' => (int) $patient->ID])->first();
        if (!$template) {
            throw new \SilverStripe\Control\HTTPResponse_Exception($this->controller->notFound());
        }

        return $template;
    }

    private function renderTherapy(Patient $patient, IndividualTaskTemplate $template, FormSpec $form): DBHTMLText
    {
        $heading = $template->isInDB() ? (string) $template->Title : _t(__CLASS__ . '.NEW_TASK', 'Novi zadatak / terapija');

        return $this->render('Form', [
            'Heading' => $heading,
            'Subheading' => $patient->getFullName(),
            'Intro' => $template->isInDB()
                ? _t(__CLASS__ . '.THERAPY_INTRO_EDIT', 'Promjena od određenog datuma: popunite „Promjena važi od“. Bez tog datuma izmjena važi odmah, uključujući preostale današnje termine.')
                : null,
            'Form' => $form->toTemplate(),
            'BackLink' => $this->link('view', (int) $patient->ID) . '#therapy',
        ], $heading);
    }

    private function therapyForm(Patient $patient, IndividualTaskTemplate $template): FormSpec
    {
        $form = new FormSpec(
            $this->link('therapysave', (int) $patient->ID, $template->isInDB() ? (string) $template->ID : 'new'),
            _t(__CLASS__ . '.SAVE', 'Sačuvaj'),
            $this->link('view', (int) $patient->ID) . '#therapy'
        );
        self::addTemplateFields($form, $template);
        $labels = $template->fieldLabels(false);
        $form->heading(_t(__CLASS__ . '.H_PERIOD', 'Period'))
            ->add('StartDate', $labels['StartDate'], 'date', ['required' => true])
            ->add('EndDate', $labels['EndDate'], 'date', ['description' => _t(__CLASS__ . '.END_DESC', 'Prazno = bez kraja.')])
            ->add('IsOneOff', $labels['IsOneOff'], 'checkbox');
        if ($template->isInDB() && !$template->IsOneOff) {
            $form->add('EffectiveFrom', _t(__CLASS__ . '.EFFECTIVE', 'Promjena važi od'), 'date', [
                'description' => _t(__CLASS__ . '.EFFECTIVE_DESC', 'Npr. sutra: dosadašnja terapija ostaje u historiji, nova počinje tog dana.'),
            ]);
        }

        return $form;
    }

    /** @return array<string,mixed> */
    private function therapyValues(IndividualTaskTemplate $template): array
    {
        if (!$template->isInDB()) {
            return [
                'Category' => TaskTemplate::CATEGORY_THERAPY,
                'IsActive' => true,
                'DaysOfWeek' => array_map('strval', array_keys(DaysOfWeek::options())),
                'StartDate' => $this->clock()->today()->format('Y-m-d'),
                'Route' => 'Oral',
            ];
        }

        return self::templateValues($template) + [
            'StartDate' => $template->StartDate,
            'EndDate' => $template->EndDate,
            'IsOneOff' => (bool) $template->IsOneOff,
        ];
    }

    /* ------------------------------------------------------------ globals */

    protected function globals(HTTPRequest $request, ?int $id): HTTPResponse
    {
        /** @var Patient $patient */
        $patient = $this->findOr404(Patient::class, $id);
        $back = $this->link('view', (int) $patient->ID) . '#globals';
        $this->requirePost($request, $back);

        $valid = array_map('intval', GlobalTaskTemplate::get()->column('ID'));
        $ids = array_values(array_intersect(array_map('intval', (array) $request->postVar('Globals')), $valid));
        $patient->AssignedGlobalTasks()->setByIDList($ids);

        return $this->redirect($back, _t(__CLASS__ . '.GLOBALS_SAVED', 'Globalni zadaci su ažurirani.'));
    }

    /* ------------------------------------------------- shared template helpers */

    /**
     * Fields shared by global and individual task templates.
     */
    public static function addTemplateFields(FormSpec $form, TaskTemplate $template): void
    {
        $labels = $template->fieldLabels(false);
        $vitals = VitalParameterDefinition::get()->filter('IsActive', true)->map('ID', 'LabelWithUnit')->toArray();

        $form->heading(_t(__CLASS__ . '.H_TASK', 'Zadatak'))
            ->add('Title', $labels['Title'], 'text', ['required' => true])
            ->add('Category', $labels['Category'], 'select', ['options' => TaskTemplate::categoryOptions(), 'required' => true])
            ->add('ScheduledTime', $labels['ScheduledTime'], 'time', ['required' => true])
            ->add('IsActive', $labels['IsActive'], 'checkbox')
            ->add('DaysOfWeek', $labels['DaysOfWeek'], 'checkboxes', ['options' => DaysOfWeek::options()])
            ->add('Instructions', $labels['Instructions'], 'textarea', ['rows' => 2])
            ->heading(
                _t(__CLASS__ . '.H_THERAPY', 'Terapija'),
                _t(__CLASS__ . '.H_THERAPY_DESC', 'Samo za kategoriju „Terapija“.')
            )
            ->add('Medication', $labels['Medication'], 'text', ['placeholder' => 'Metformin 500 mg'])
            ->add('Dose', $labels['Dose'], 'text', ['placeholder' => '1 tableta'])
            ->add('Route', $labels['Route'], 'select', ['options' => TaskTemplate::routeOptions(), 'empty' => '—'])
            ->heading(
                _t(__CLASS__ . '.H_VITALS', 'Vitalni parametri'),
                _t(__CLASS__ . '.H_VITALS_DESC', 'Samo za kategoriju „Vitalni parametri“.')
            )
            ->add('VitalParameterIDs', $labels['VitalParameterIDs'], 'checkboxes', ['options' => $vitals]);
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function applyTemplateData(TaskTemplate $template, array $data): void
    {
        foreach (['Title', 'Category', 'ScheduledTime', 'Instructions', 'Medication', 'Dose', 'Route'] as $field) {
            if (array_key_exists($field, $data)) {
                $template->setField($field, $data[$field] === '' ? null : $data[$field]);
            }
        }
        $template->IsActive = (bool) ($data['IsActive'] ?? false);
        $template->DaysOfWeek = DaysOfWeek::encode(array_map('intval', (array) ($data['DaysOfWeek'] ?? [])));
        $template->VitalParameterIDs = (string) json_encode(array_map('strval', (array) ($data['VitalParameterIDs'] ?? [])));
        if ($template instanceof IndividualTaskTemplate) {
            foreach (['StartDate', 'EndDate'] as $field) {
                if (array_key_exists($field, $data)) {
                    $template->setField($field, $data[$field] ?: null);
                }
            }
            $template->IsOneOff = (bool) ($data['IsOneOff'] ?? false);
        }
    }

    /** @return array<string,mixed> */
    public static function templateValues(TaskTemplate $template): array
    {
        return [
            'Title' => $template->Title,
            'Category' => $template->Category,
            'ScheduledTime' => $template->ScheduledTime,
            'IsActive' => (bool) $template->IsActive,
            'DaysOfWeek' => array_map('strval', $template->getDays()),
            'Instructions' => $template->Instructions,
            'Medication' => $template->Medication,
            'Dose' => $template->Dose,
            'Route' => $template->Route,
            'VitalParameterIDs' => array_map('strval', $template->getVitalParameterIdList()),
        ];
    }

    /* ------------------------------------------------------------ text <-> html */

    public static function htmlToText(string $html): string
    {
        $text = preg_replace(['#<br\s*/?>\r?\n?#i', '#</p>\s*#i'], ["\n", "\n\n"], $html) ?? $html;

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Plain text from the frontend is stored as escaped paragraphs (never raw HTML from a textarea).
     */
    public static function textToHtml(string $text): ?string
    {
        $text = trim(str_replace("\r\n", "\n", $text));
        if ($text === '') {
            return null;
        }
        $paragraphs = preg_split('/\n{2,}/', $text) ?: [$text];

        return implode('', array_map(
            static fn (string $p): string => '<p>' . nl2br(htmlspecialchars(trim($p), ENT_QUOTES, 'UTF-8'), false) . '</p>',
            $paragraphs
        ));
    }
}
