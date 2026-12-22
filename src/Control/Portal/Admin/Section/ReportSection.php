<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal\Admin\Section;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBHTMLText;
use YouWillLikeIT\CareHome\Control\Admin\MedicalReportController;
use YouWillLikeIT\CareHome\Control\Portal\Admin\AdminSection;
use YouWillLikeIT\CareHome\Model\Patient\Patient;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;
use YouWillLikeIT\CareHome\Service\MedicalReportService;

/**
 * Medical PDF reports for users with CAREHOME_REPORTS (e.g. the physician), without resident editing.
 */
class ReportSection extends AdminSection
{
    public function permission(): string
    {
        return CareHomePermissions::REPORTS;
    }

    public function title(): string
    {
        return _t(__CLASS__ . '.TITLE', 'Izvještaji');
    }

    public function description(): string
    {
        return _t(__CLASS__ . '.DESC', 'Ljekarski PDF: vitalni parametri, terapija, napomene.');
    }

    public function icon(): string
    {
        return 'M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6ZM14 3v6h6M8 13h8M8 17h5';
    }

    public function allowedActions(): array
    {
        return ['index'];
    }

    protected function index(HTTPRequest $request): DBHTMLText
    {
        $q = trim((string) $request->getVar('q'));
        $list = $request->getVar('all') ? Patient::get() : Patient::get()->filter('Status', Patient::STATUS_ACTIVE);
        if ($q !== '') {
            $list = $list->filterAny(['FirstName:PartialMatch' => $q, 'LastName:PartialMatch' => $q]);
        }

        $today = $this->clock()->today();
        $rows = ArrayList::create();
        foreach ($list as $patient) {
            $links = ArrayList::create();
            foreach ([7, 14, 30] as $days) {
                $links->push(ArrayData::create([
                    'Label' => _t(__CLASS__ . '.DAYS', '{days} dana', ['days' => $days]),
                    'Link' => MedicalReportController::pdfLinkForDays((int) $patient->ID, $days),
                ]));
            }
            $rows->push(ArrayData::create([
                'Patient' => $patient,
                'Links' => $links,
                'CustomAction' => MedicalReportController::pdfAction((int) $patient->ID),
            ]));
        }

        return $this->render('ReportList', [
            'Rows' => $rows,
            'Query' => $q,
            'ShowAll' => (bool) $request->getVar('all'),
            'SearchAction' => $this->link(),
            'DefaultFrom' => $today->modify('-13 days')->format('Y-m-d'),
            'DefaultTo' => $today->format('Y-m-d'),
            'MaxDays' => MedicalReportService::singleton()->maxDays(),
        ]);
    }
}
