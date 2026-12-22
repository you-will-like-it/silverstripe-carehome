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
use YouWillLikeIT\CareHome\Control\Portal\Admin\AdminSection;
use YouWillLikeIT\CareHome\Control\Portal\Admin\FormSpec;
use YouWillLikeIT\CareHome\Model\Patient\Patient;
use YouWillLikeIT\CareHome\Model\Task\DaysOfWeek;
use YouWillLikeIT\CareHome\Model\Task\GlobalTaskTemplate;
use YouWillLikeIT\CareHome\Model\Task\TaskTemplate;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;

/**
 * Global task templates (shared by many residents) incl. resident assignment.
 */
class TemplateSection extends AdminSection
{
    public function permission(): string
    {
        return CareHomePermissions::ADMIN;
    }

    public function title(): string
    {
        return _t(__CLASS__ . '.TITLE', 'Globalni zadaci');
    }

    public function description(): string
    {
        return _t(__CLASS__ . '.DESC', 'Ponavljajući zadaci za više štićenika: mjerenja, higijena, ishrana.');
    }

    public function icon(): string
    {
        return 'M9 11l3 3 8-8M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9';
    }

    public function allowedActions(): array
    {
        return ['index', 'edit', 'save', 'delete'];
    }

    protected function index(HTTPRequest $request): DBHTMLText
    {
        $rows = ArrayList::create();
        foreach (GlobalTaskTemplate::get()->sort(['IsActive' => 'DESC', 'ScheduledTime' => 'ASC']) as $template) {
            $rows->push(ArrayData::create([
                'Template' => $template,
                'PatientCount' => $template->PatientLinks()->count(),
                'EditLink' => $this->link('edit', (int) $template->ID),
            ]));
        }

        return $this->render('TemplateList', [
            'Rows' => $rows,
            'NewLink' => $this->link('edit'),
        ]);
    }

    protected function edit(HTTPRequest $request, ?int $id): DBHTMLText
    {
        /** @var GlobalTaskTemplate $template */
        $template = $id ? $this->findOr404(GlobalTaskTemplate::class, $id) : GlobalTaskTemplate::create();
        $values = $template->isInDB()
            ? ResidentSection::templateValues($template) + [
                'Patients' => array_map('strval', $template->PatientLinks()->column('PatientID')),
            ]
            : [
                'Category' => TaskTemplate::CATEGORY_OTHER,
                'IsActive' => true,
                'DaysOfWeek' => array_map('strval', array_keys(DaysOfWeek::options())),
            ];

        return $this->renderForm($template, $this->form($template)->fill($values));
    }

    protected function save(HTTPRequest $request, ?int $id): HTTPResponse|DBHTMLText
    {
        /** @var GlobalTaskTemplate $template */
        $template = $id ? $this->findOr404(GlobalTaskTemplate::class, $id) : GlobalTaskTemplate::create();
        $this->requirePost($request, $this->link('edit', $id));
        $form = $this->form($template);
        $data = $form->read($request);
        ResidentSection::applyTemplateData($template, $data);

        if (!$form->hasErrors()) {
            try {
                DB::get_conn()->withTransaction(function () use ($template, $data): void {
                    $template->write();
                    $template->Patients()->setByIDList(array_map('intval', $data['Patients'] ?? []));
                }, null, false, false);

                return $this->redirect($this->link(), _t(__CLASS__ . '.SAVED', 'Zadatak „{title}" je sačuvan; dnevni zadaci su ažurirani.', [
                    'title' => $template->Title,
                ]));
            } catch (ValidationException $e) {
                $form->absorb($e);
            }
        }

        return $this->renderForm($template, $form);
    }

    protected function delete(HTTPRequest $request, ?int $id): HTTPResponse
    {
        /** @var GlobalTaskTemplate $template */
        $template = $this->findOr404(GlobalTaskTemplate::class, $id);
        $this->requirePost($request, $this->link('edit', $id));
        $title = (string) $template->Title;
        // open future tasks are removed by the template's resync; recorded tasks stay (snapshot)
        $template->delete();

        return $this->redirect($this->link(), _t(__CLASS__ . '.DELETED', 'Zadatak „{title}" je obrisan. Evidentirani zadaci ostaju u historiji.', [
            'title' => $title,
        ]));
    }

    private function form(GlobalTaskTemplate $template): FormSpec
    {
        $form = new FormSpec(
            $this->link('save', $template->isInDB() ? (int) $template->ID : null),
            _t(__CLASS__ . '.SAVE', 'Sačuvaj'),
            $this->link()
        );
        ResidentSection::addTemplateFields($form, $template);

        $patients = [];
        foreach (Patient::get()->filter('Status', Patient::STATUS_ACTIVE) as $patient) {
            $patients[(int) $patient->ID] = $patient->getFullName() . ' · ' . $patient->getBedTitle();
        }
        $form->heading(_t(__CLASS__ . '.H_PATIENTS', 'Štićenici'))
            ->add('Patients', _t(__CLASS__ . '.PATIENTS', 'Dodijeljeno štićenicima'), 'checkboxes', ['options' => $patients]);

        return $form;
    }

    private function renderForm(GlobalTaskTemplate $template, FormSpec $form): DBHTMLText
    {
        $title = $template->isInDB() ? (string) $template->Title : _t(__CLASS__ . '.NEW', 'Novi globalni zadatak');

        return $this->render('Form', [
            'Heading' => $title,
            'Intro' => _t(__CLASS__ . '.INTRO', 'Izmjena se odmah primjenjuje na otvorene buduće zadatke; odrađeni ostaju nepromijenjeni.'),
            'Form' => $form->toTemplate(),
            'DeleteAction' => $template->isInDB() ? $this->link('delete', (int) $template->ID) : null,
            'DeleteAllowed' => $template->isInDB(),
            'BackLink' => $this->link(),
        ], $title);
    }
}
