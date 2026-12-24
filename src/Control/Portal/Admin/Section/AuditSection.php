<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal\Admin\Section;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Model\List\PaginatedList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBHTMLText;
use YouWillLikeIT\CareHome\Control\Portal\Admin\AdminSection;
use YouWillLikeIT\CareHome\Model\Audit\AuditLogEntry;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;
use YouWillLikeIT\CareHome\Service\AuditContext;

/**
 * Read-only audit trail with filters and a before/after view per entry.
 */
class AuditSection extends AdminSection
{
    public function permission(): string
    {
        return CareHomePermissions::AUDIT;
    }

    public function title(): string
    {
        return _t(__CLASS__ . '.TITLE', 'Audit log');
    }

    public function description(): string
    {
        return _t(__CLASS__ . '.DESC', 'Ko je šta promijenio i kada, sa vrijednostima prije i poslije.');
    }

    public function icon(): string
    {
        return 'M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z';
    }

    public function allowedActions(): array
    {
        return ['index', 'entry'];
    }

    protected function index(HTTPRequest $request): DBHTMLText
    {
        $f = [
            'from' => $this->clock()->parseDate((string) $request->getVar('from'))?->format('Y-m-d'),
            'to' => $this->clock()->parseDate((string) $request->getVar('to'))?->format('Y-m-d'),
            'action' => (string) $request->getVar('action'),
            'channel' => (string) $request->getVar('channel'),
            'type' => (string) $request->getVar('type'),
            'q' => trim((string) $request->getVar('q')),
        ];

        $list = AuditLogEntry::get();
        if ($f['from']) {
            $list = $list->filter('Created:GreaterThanOrEqual', $f['from'] . ' 00:00:00');
        }
        if ($f['to']) {
            $list = $list->filter('Created:LessThanOrEqual', $f['to'] . ' 23:59:59');
        }
        if (array_key_exists($f['action'], $this->actionOptions())) {
            $list = $list->filter('Action', $f['action']);
        }
        if (array_key_exists($f['channel'], $this->channelOptions())) {
            $list = $list->filter('Channel', $f['channel']);
        }
        $types = $this->typeOptions();
        if (array_key_exists($f['type'], $types)) {
            $list = $list->filter('ObjectClass', $f['type']);
        }
        if ($f['q'] !== '') {
            $list = $list->filterAny(['ObjectTitle:PartialMatch' => $f['q'], 'ActorName:PartialMatch' => $f['q']]);
        }

        $entries = PaginatedList::create($list, $request)->setPageLength(50);
        $rows = ArrayList::create();
        foreach ($entries as $entry) {
            $rows->push(ArrayData::create([
                'Entry' => $entry,
                'Link' => $this->link('entry', (int) $entry->ID),
            ]));
        }

        return $this->render('AuditList', [
            'Rows' => $rows,
            'Pagination' => $entries,
            'Filter' => ArrayData::create($f),
            'ActionOptions' => $this->options($this->actionOptions(), $f['action']),
            'ChannelOptions' => $this->options($this->channelOptions(), $f['channel']),
            'TypeOptions' => $this->options($types, $f['type']),
            'FilterAction' => $this->link(),
        ]);
    }

    protected function entry(HTTPRequest $request, ?int $id): DBHTMLText
    {
        /** @var AuditLogEntry $entry */
        $entry = $this->findOr404(AuditLogEntry::class, $id);
        $changes = ArrayList::create();
        foreach ($entry->getDecodedChanges() as $field => $change) {
            $changes->push(ArrayData::create([
                'Field' => $field,
                'Before' => self::stringify($change['before'] ?? null),
                'After' => self::stringify($change['after'] ?? null),
            ]));
        }

        return $this->render('AuditEntry', [
            'Entry' => $entry,
            'Changes' => $changes,
            'BackLink' => $this->link(),
        ], $entry->getActionLabel() . ' · ' . $entry->ObjectTitle);
    }

    /** @return array<string,string> */
    private function actionOptions(): array
    {
        $options = [];
        foreach ([
            AuditLogEntry::ACTION_CREATE, AuditLogEntry::ACTION_UPDATE, AuditLogEntry::ACTION_DELETE,
            AuditLogEntry::ACTION_LOGIN, AuditLogEntry::ACTION_LOGIN_FAILED, AuditLogEntry::ACTION_LOGOUT,
            AuditLogEntry::ACTION_EVENT,
        ] as $action) {
            $options[$action] = AuditLogEntry::create(['Action' => $action])->getActionLabel();
        }

        return $options;
    }

    /** @return array<string,string> */
    private function channelOptions(): array
    {
        return [
            AuditContext::CHANNEL_CMS => 'CMS',
            AuditContext::CHANNEL_PORTAL => _t(__CLASS__ . '.CH_PORTAL', 'Portal'),
            AuditContext::CHANNEL_KITCHEN => _t(__CLASS__ . '.CH_KITCHEN', 'Kuhinja'),
            AuditContext::CHANNEL_ADMIN => _t(__CLASS__ . '.CH_ADMIN', 'Uprava'),
            AuditContext::CHANNEL_CLI => 'CLI',
            AuditContext::CHANNEL_SYSTEM => _t(__CLASS__ . '.CH_SYSTEM', 'Sistem'),
        ];
    }

    /** @return array<string,string> */
    private function typeOptions(): array
    {
        $options = [];
        foreach (AuditLogEntry::get()->columnUnique('ObjectClass') as $class) {
            if ($class && class_exists($class)) {
                $options[$class] = DataObject::singleton($class)->i18n_singular_name();
            }
        }
        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    /**
     * @param array<string,string> $options
     */
    private function options(array $options, string $selected): ArrayList
    {
        $list = ArrayList::create();
        foreach ($options as $value => $label) {
            $list->push(ArrayData::create(['Value' => $value, 'Label' => $label, 'Selected' => $value === $selected]));
        }

        return $list;
    }

    private static function stringify(mixed $value): string
    {
        if ($value === null) {
            return '∅';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
    }
}
