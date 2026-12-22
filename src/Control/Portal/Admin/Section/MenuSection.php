<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal\Admin\Section;

use DateTimeImmutable;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBHTMLText;
use YouWillLikeIT\CareHome\Control\Portal\Admin\AdminSection;
use YouWillLikeIT\CareHome\Control\Portal\Admin\FormSpec;
use YouWillLikeIT\CareHome\Control\Portal\KitchenController;
use YouWillLikeIT\CareHome\Model\Kitchen\WeeklyMenuItem;
use YouWillLikeIT\CareHome\Model\Patient\DietaryTag;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;

/**
 * Weekly menu (lunch/dinner options per day), copy of the previous week, dietary tags.
 */
class MenuSection extends AdminSection
{
    public function permission(): string
    {
        return CareHomePermissions::ADMIN;
    }

    public function title(): string
    {
        return _t(__CLASS__ . '.TITLE', 'Jelovnik');
    }

    public function description(): string
    {
        return _t(__CLASS__ . '.DESC', 'Sedmični jelovnik i dijetetske oznake.');
    }

    public function icon(): string
    {
        return 'M4 3v8a3 3 0 0 0 6 0V3M7 3v18M17 3c-2 2-3 5-3 8h3v10';
    }

    public function allowedActions(): array
    {
        return ['index', 'item', 'itemsave', 'itemdelete', 'copyweek', 'tags', 'tag', 'tagsave', 'tagdelete'];
    }

    /* ------------------------------------------------------------ week */

    protected function index(HTTPRequest $request): DBHTMLText
    {
        $monday = $this->weekStart((string) $request->getVar('week'));
        $days = ArrayList::create();
        for ($i = 0; $i < 7; $i++) {
            $day = $monday->modify("+$i days");
            $ymd = $day->format('Y-m-d');
            $meals = ArrayList::create();
            foreach (WeeklyMenuItem::mealTypeOptions() as $mealType => $label) {
                $items = ArrayList::create();
                foreach (WeeklyMenuItem::get()->filter(['MenuDate' => $ymd, 'MealType' => $mealType])->sort('OptionName') as $item) {
                    $items->push(ArrayData::create([
                        'Item' => $item,
                        'EditLink' => $this->link('item', (int) $item->ID),
                    ]));
                }
                $meals->push(ArrayData::create([
                    'Label' => $label,
                    'Items' => $items,
                    'NewLink' => $this->link('item', 'new') . '?' . http_build_query(['date' => $ymd, 'meal' => $mealType]),
                ]));
            }
            $days->push(ArrayData::create([
                'Date' => DBField::create_field('Date', $ymd),
                'IsToday' => $ymd === $this->clock()->today()->format('Y-m-d'),
                'Meals' => $meals,
            ]));
        }

        return $this->render('MenuWeek', [
            'Days' => $days,
            'WeekLabel' => $monday->format('d.m.') . ' – ' . $monday->modify('+6 days')->format('d.m.Y.'),
            'PrevLink' => $this->link() . '?week=' . $monday->modify('-7 days')->format('Y-m-d'),
            'NextLink' => $this->link() . '?week=' . $monday->modify('+7 days')->format('Y-m-d'),
            'TodayLink' => $this->link(),
            'CopyAction' => $this->link('copyweek') . '?week=' . $monday->format('Y-m-d'),
            'TagsLink' => $this->link('tags'),
            'KitchenLink' => KitchenController::printLink('week'),
        ]);
    }

    /**
     * Copies last week's items into this week, only for days that have no items yet.
     */
    protected function copyweek(HTTPRequest $request): HTTPResponse
    {
        $monday = $this->weekStart((string) $request->getVar('week'));
        $back = $this->link() . '?week=' . $monday->format('Y-m-d');
        $this->requirePost($request, $back);

        $copied = 0;
        DB::get_conn()->withTransaction(function () use ($monday, &$copied): void {
            for ($i = 0; $i < 7; $i++) {
                $target = $monday->modify("+$i days")->format('Y-m-d');
                if (WeeklyMenuItem::get()->filter('MenuDate', $target)->exists()) {
                    continue;
                }
                $source = $monday->modify('+' . ($i - 7) . ' days')->format('Y-m-d');
                foreach (WeeklyMenuItem::get()->filter('MenuDate', $source) as $item) {
                    $copy = WeeklyMenuItem::create([
                        'MenuDate' => $target,
                        'MealType' => $item->MealType,
                        'OptionName' => $item->OptionName,
                        'Description' => $item->Description,
                    ]);
                    $copy->write();
                    $copy->NotSuitableFor()->setByIDList($item->NotSuitableFor()->column('ID'));
                    $copied++;
                }
            }
        }, null, false, false);

        return $this->redirect($back, $copied
            ? _t(__CLASS__ . '.COPIED', 'Kopirano {count} stavki iz prethodne sedmice (samo dani bez jelovnika).', ['count' => $copied])
            : _t(__CLASS__ . '.NOTHING_COPIED', 'Ništa nije kopirano: svi dani već imaju jelovnik ili prethodna sedmica je prazna.'));
    }

    private function weekStart(string $ymd): DateTimeImmutable
    {
        $date = $this->clock()->parseDate($ymd) ?? $this->clock()->today();

        return $date->modify('-' . ((int) $date->format('N') - 1) . ' days');
    }

    /* ------------------------------------------------------------ items */

    protected function item(HTTPRequest $request, ?int $id): DBHTMLText
    {
        /** @var WeeklyMenuItem $item */
        $item = $id ? $this->findOr404(WeeklyMenuItem::class, $id) : WeeklyMenuItem::create();
        $values = $item->isInDB()
            ? [
                'MenuDate' => $item->MenuDate,
                'MealType' => $item->MealType,
                'OptionName' => $item->OptionName,
                'Description' => $item->Description,
                'NotSuitableFor' => array_map('strval', $item->NotSuitableFor()->column('ID')),
            ]
            : [
                'MenuDate' => $this->clock()->parseDate((string) $request->getVar('date'))?->format('Y-m-d')
                    ?? $this->clock()->today()->modify('+1 day')->format('Y-m-d'),
                'MealType' => array_key_exists((string) $request->getVar('meal'), WeeklyMenuItem::mealTypeOptions())
                    ? (string) $request->getVar('meal')
                    : WeeklyMenuItem::MEAL_LUNCH,
            ];

        return $this->renderItem($item, $this->itemForm($item)->fill($values));
    }

    protected function itemsave(HTTPRequest $request, ?int $id): HTTPResponse|DBHTMLText
    {
        /** @var WeeklyMenuItem $item */
        $item = $id ? $this->findOr404(WeeklyMenuItem::class, $id) : WeeklyMenuItem::create();
        $this->requirePost($request, $this->link('item', $id ?? 'new'));
        $form = $this->itemForm($item);
        $data = $form->read($request);
        $item->MenuDate = $data['MenuDate'];
        $item->MealType = $data['MealType'];
        $item->OptionName = $data['OptionName'];
        $item->Description = $data['Description'] ?: null;

        if (!$form->hasErrors()) {
            try {
                DB::get_conn()->withTransaction(function () use ($item, $data): void {
                    $item->write();
                    $item->NotSuitableFor()->setByIDList(array_map('intval', $data['NotSuitableFor'] ?? []));
                }, null, false, false);

                return $this->redirect(
                    $this->link() . '?week=' . $item->MenuDate,
                    _t(__CLASS__ . '.ITEM_SAVED', '„{name}" je sačuvan.', ['name' => $item->OptionName])
                );
            } catch (ValidationException $e) {
                $form->absorb($e);
            }
        }

        return $this->renderItem($item, $form);
    }

    protected function itemdelete(HTTPRequest $request, ?int $id): HTTPResponse
    {
        /** @var WeeklyMenuItem $item */
        $item = $this->findOr404(WeeklyMenuItem::class, $id);
        $this->requirePost($request, $this->link('item', $id));
        if ($item->Selections()->exists()) {
            return $this->redirect($this->link('item', $id), _t(
                __CLASS__ . '.ITEM_IN_USE',
                'Ovaj meni su štićenici već izabrali i ne može se obrisati. Promijenite naziv ili opis.'
            ), 'error');
        }
        $week = (string) $item->MenuDate;
        $name = (string) $item->OptionName;
        $item->NotSuitableFor()->removeAll();
        $item->delete();

        return $this->redirect($this->link() . '?week=' . $week, _t(__CLASS__ . '.ITEM_DELETED', '„{name}" je obrisan.', ['name' => $name]));
    }

    private function itemForm(WeeklyMenuItem $item): FormSpec
    {
        $labels = $item->fieldLabels(false);
        $locked = $item->isInDB() && $item->Selections()->exists();

        return (new FormSpec(
            $this->link('itemsave', $item->isInDB() ? (int) $item->ID : null),
            _t(__CLASS__ . '.SAVE', 'Sačuvaj'),
            $this->link() . ($item->MenuDate ? '?week=' . $item->MenuDate : '')
        ))
            ->add('MenuDate', $labels['MenuDate'], 'date', [
                'required' => true,
                'description' => $locked ? _t(__CLASS__ . '.LOCKED', 'Datum i obrok se ne mogu mijenjati: postoje izbori za ovaj meni.') : null,
            ])
            ->add('MealType', $labels['MealType'], 'select', ['options' => WeeklyMenuItem::mealTypeOptions(), 'required' => true])
            ->add('OptionName', $labels['OptionName'], 'text', ['required' => true, 'placeholder' => 'Meni A – Pileći file'])
            ->add('Description', $labels['Description'], 'textarea', ['rows' => 2])
            ->add('NotSuitableFor', $labels['NotSuitableFor'], 'checkboxes', [
                'options' => DietaryTag::get()->map('ID', 'Title')->toArray(),
                'description' => _t(__CLASS__ . '.UNSUITABLE_DESC', 'Štićenicima s ovim oznakama jelo se neće nuditi.'),
            ]);
    }

    private function renderItem(WeeklyMenuItem $item, FormSpec $form): DBHTMLText
    {
        $title = $item->isInDB() ? (string) $item->OptionName : _t(__CLASS__ . '.NEW_ITEM', 'Nova stavka jelovnika');

        return $this->render('Form', [
            'Heading' => $title,
            'Subheading' => $item->isInDB()
                ? $item->dbObject('MenuDate')->Format('EEEE, dd.MM.yyyy') . ' · ' . $item->getMealTypeLabel()
                    . ' · ' . _t(__CLASS__ . '.SELECTED', 'odabralo: {count}', ['count' => $item->getSelectionCount()])
                : null,
            'Form' => $form->toTemplate(),
            'DeleteAction' => $item->isInDB() ? $this->link('itemdelete', (int) $item->ID) : null,
            'DeleteAllowed' => $item->isInDB() && !$item->Selections()->exists(),
            'BackLink' => $this->link() . ($item->MenuDate ? '?week=' . $item->MenuDate : ''),
        ], $title);
    }

    /* ------------------------------------------------------------ tags */

    protected function tags(HTTPRequest $request): DBHTMLText
    {
        $rows = ArrayList::create();
        foreach (DietaryTag::get() as $tag) {
            $rows->push(ArrayData::create([
                'Tag' => $tag,
                'PatientCount' => $tag->Patients()->count(),
                'EditLink' => $this->link('tag', (int) $tag->ID),
            ]));
        }

        return $this->render('TagList', [
            'Rows' => $rows,
            'NewLink' => $this->link('tag', 'new'),
            'BackLink' => $this->link(),
        ], _t(__CLASS__ . '.TAGS', 'Dijetetske oznake'));
    }

    protected function tag(HTTPRequest $request, ?int $id): DBHTMLText
    {
        /** @var DietaryTag $tag */
        $tag = $id ? $this->findOr404(DietaryTag::class, $id) : DietaryTag::create();

        return $this->renderTag($tag, $this->tagForm($tag)->fill(['Title' => $tag->Title, 'Description' => $tag->Description]));
    }

    protected function tagsave(HTTPRequest $request, ?int $id): HTTPResponse|DBHTMLText
    {
        /** @var DietaryTag $tag */
        $tag = $id ? $this->findOr404(DietaryTag::class, $id) : DietaryTag::create();
        $this->requirePost($request, $this->link('tag', $id ?? 'new'));
        $form = $this->tagForm($tag);
        $data = $form->read($request);
        $tag->Title = $data['Title'];
        $tag->Description = $data['Description'] ?: null;
        if (!$this->tryWrite($tag, $form)) {
            return $this->renderTag($tag, $form);
        }

        return $this->redirect($this->link('tags'), _t(__CLASS__ . '.TAG_SAVED', 'Oznaka „{title}" je sačuvana.', ['title' => $tag->Title]));
    }

    protected function tagdelete(HTTPRequest $request, ?int $id): HTTPResponse
    {
        /** @var DietaryTag $tag */
        $tag = $this->findOr404(DietaryTag::class, $id);
        $this->requirePost($request, $this->link('tag', $id));
        $title = (string) $tag->Title;
        $tag->Patients()->removeAll();
        $tag->UnsuitableMenuItems()->removeAll();
        $tag->delete();

        return $this->redirect($this->link('tags'), _t(__CLASS__ . '.TAG_DELETED', 'Oznaka „{title}" je obrisana.', ['title' => $title]));
    }

    private function tagForm(DietaryTag $tag): FormSpec
    {
        $labels = $tag->fieldLabels(false);

        return (new FormSpec(
            $this->link('tagsave', $tag->isInDB() ? (int) $tag->ID : null),
            _t(__CLASS__ . '.SAVE', 'Sačuvaj'),
            $this->link('tags')
        ))
            ->add('Title', $labels['Title'], 'text', ['required' => true, 'placeholder' => 'Dijabetes'])
            ->add('Description', $labels['Description'], 'textarea', ['rows' => 2]);
    }

    private function renderTag(DietaryTag $tag, FormSpec $form): DBHTMLText
    {
        $title = $tag->isInDB() ? (string) $tag->Title : _t(__CLASS__ . '.NEW_TAG', 'Nova dijetetska oznaka');

        return $this->render('Form', [
            'Heading' => $title,
            'Intro' => $tag->isInDB()
                ? _t(__CLASS__ . '.TAG_INTRO', 'Brisanje uklanja oznaku sa {count} štićenika i sa svih jela.', ['count' => $tag->Patients()->count()])
                : null,
            'Form' => $form->toTemplate(),
            'DeleteAction' => $tag->isInDB() ? $this->link('tagdelete', (int) $tag->ID) : null,
            'DeleteAllowed' => $tag->isInDB(),
            'BackLink' => $this->link('tags'),
        ], $title);
    }
}
