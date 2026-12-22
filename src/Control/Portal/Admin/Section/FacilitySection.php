<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal\Admin\Section;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBHTMLText;
use YouWillLikeIT\CareHome\Control\Admin\QrPrintController;
use YouWillLikeIT\CareHome\Control\Portal\Admin\AdminSection;
use YouWillLikeIT\CareHome\Control\Portal\Admin\FormSpec;
use YouWillLikeIT\CareHome\Model\Facility\FacilityBed;
use YouWillLikeIT\CareHome\Model\Facility\FacilityRoom;
use YouWillLikeIT\CareHome\Model\Facility\FacilityZone;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;
use YouWillLikeIT\CareHome\Service\ZoneScope;

/**
 * Facility: zone tree (building › wing › floor), rooms, beds, QR labels.
 * Routes: zone/{id|new}, room/{id|new}?zone=, bed/{id|new}?room=, *save, *delete.
 */
class FacilitySection extends AdminSection
{
    public function permission(): string
    {
        return CareHomePermissions::ADMIN;
    }

    public function title(): string
    {
        return _t(__CLASS__ . '.TITLE', 'Smještaj');
    }

    public function description(): string
    {
        return _t(__CLASS__ . '.DESC', 'Zgrade, spratovi, sobe, kreveti i QR oznake.');
    }

    public function icon(): string
    {
        return 'M3 11.5 12 4l9 7.5M5 10v10h14V10';
    }

    public function allowedActions(): array
    {
        return ['index', 'zone', 'zonesave', 'zonedelete', 'room', 'roomsave', 'roomdelete', 'bed', 'bedsave', 'beddelete'];
    }

    protected function index(HTTPRequest $request): DBHTMLText
    {
        return $this->render('FacilityTree', [
            'Zones' => $this->tree(0, 0),
            'NewZoneLink' => $this->link('zone', 'new'),
            'QrAllLinks' => null,
        ]);
    }

    /**
     * Flattened tree with depth, so the template stays simple.
     */
    private function tree(int $parentId, int $depth): ArrayList
    {
        $list = ArrayList::create();
        foreach (FacilityZone::get()->filter('ParentID', $parentId) as $zone) {
            $rooms = ArrayList::create();
            foreach ($zone->Rooms() as $room) {
                $beds = ArrayList::create();
                foreach ($room->Beds() as $bed) {
                    $patient = $bed->CurrentPatient();
                    $beds->push(ArrayData::create([
                        'Bed' => $bed,
                        'Patient' => $patient,
                        'EditLink' => $this->link('bed', (int) $bed->ID),
                        'QrLink' => QrPrintController::linkFor('bed', (int) $bed->ID),
                    ]));
                }
                $rooms->push(ArrayData::create([
                    'Room' => $room,
                    'Beds' => $beds,
                    'EditLink' => $this->link('room', (int) $room->ID),
                    'NewBedLink' => $this->link('bed', 'new') . '?room=' . $room->ID,
                    'QrLink' => QrPrintController::linkFor('room', (int) $room->ID),
                ]));
            }
            $list->push(ArrayData::create([
                'Zone' => $zone,
                'Depth' => $depth,
                'Indent' => $depth * 1.5,
                'Rooms' => $rooms,
                'EditLink' => $this->link('zone', (int) $zone->ID),
                'NewChildLink' => $this->link('zone', 'new') . '?parent=' . $zone->ID,
                'NewRoomLink' => $this->link('room', 'new') . '?zone=' . $zone->ID,
                'QrLink' => QrPrintController::linkFor('zone', (int) $zone->ID),
            ]));
            foreach ($this->tree((int) $zone->ID, $depth + 1) as $child) {
                $list->push($child);
            }
        }

        return $list;
    }

    /* ------------------------------------------------------------ zones */

    protected function zone(HTTPRequest $request, ?int $id): DBHTMLText
    {
        $zone = $id ? $this->findOr404(FacilityZone::class, $id) : FacilityZone::create();
        $values = $zone->isInDB()
            ? ['Title' => $zone->Title, 'Description' => $zone->Description, 'ParentID' => $zone->ParentID ?: null, 'Sort' => $zone->Sort]
            : ['ParentID' => (int) $request->getVar('parent') ?: null];

        return $this->renderZone($zone, $this->zoneForm($zone)->fill($values));
    }

    protected function zonesave(HTTPRequest $request, ?int $id): HTTPResponse|DBHTMLText
    {
        /** @var FacilityZone $zone */
        $zone = $id ? $this->findOr404(FacilityZone::class, $id) : FacilityZone::create();
        $this->requirePost($request, $this->link('zone', $id ?? 'new'));
        $form = $this->zoneForm($zone);
        $data = $form->read($request);
        $zone->Title = $data['Title'];
        $zone->Description = $data['Description'] ?: null;
        $zone->ParentID = (int) ($data['ParentID'] ?? 0);
        $zone->Sort = (int) ($data['Sort'] ?? 0);

        if (!$this->tryWrite($zone, $form)) {
            return $this->renderZone($zone, $form);
        }

        return $this->redirect($this->link(), _t(__CLASS__ . '.ZONE_SAVED', 'Zona „{title}" je sačuvana.', ['title' => $zone->Title]));
    }

    protected function zonedelete(HTTPRequest $request, ?int $id): HTTPResponse
    {
        /** @var FacilityZone $zone */
        $zone = $this->findOr404(FacilityZone::class, $id);
        $this->requirePost($request, $this->link('zone', $id));
        if ($zone->Children()->exists() || $zone->Rooms()->exists()) {
            return $this->redirect($this->link('zone', $id), _t(__CLASS__ . '.ZONE_NOT_EMPTY', 'Zona ima podzone ili sobe i ne može se obrisati.'), 'error');
        }
        $title = (string) $zone->Title;
        $zone->delete();

        return $this->redirect($this->link(), _t(__CLASS__ . '.ZONE_DELETED', 'Zona „{title}" je obrisana.', ['title' => $title]));
    }

    private function zoneForm(FacilityZone $zone): FormSpec
    {
        $excluded = $zone->isInDB() ? ZoneScope::singleton()->descendantIds([(int) $zone->ID]) : [];
        $parents = [];
        foreach (FacilityZone::get() as $candidate) {
            if (!in_array((int) $candidate->ID, $excluded, true)) {
                $parents[(int) $candidate->ID] = $candidate->getBreadcrumb();
            }
        }
        asort($parents, SORT_NATURAL | SORT_FLAG_CASE);
        $labels = $zone->fieldLabels(false);

        return (new FormSpec(
            $this->link('zonesave', $zone->isInDB() ? (int) $zone->ID : null),
            _t(__CLASS__ . '.SAVE', 'Sačuvaj'),
            $this->link()
        ))
            ->add('Title', $labels['Title'], 'text', ['required' => true, 'placeholder' => _t(__CLASS__ . '.ZONE_PH', 'npr. Zgrada A ili Sprat 1')])
            ->add('ParentID', $labels['Parent'], 'select', ['options' => $parents, 'empty' => _t(__CLASS__ . '.TOP', '— najviši nivo —')])
            ->add('Description', $labels['Description'], 'textarea', ['rows' => 2])
            ->add('Sort', $labels['Sort'], 'number');
    }

    private function renderZone(FacilityZone $zone, FormSpec $form): DBHTMLText
    {
        $title = $zone->isInDB() ? $zone->getBreadcrumb() : _t(__CLASS__ . '.NEW_ZONE', 'Nova zona');

        return $this->render('Form', [
            'Heading' => $title,
            'Form' => $form->toTemplate(),
            'DeleteAction' => $zone->isInDB() ? $this->link('zonedelete', (int) $zone->ID) : null,
            'DeleteAllowed' => $zone->isInDB() && !$zone->Children()->exists() && !$zone->Rooms()->exists(),
            'BackLink' => $this->link(),
        ], $title);
    }

    /* ------------------------------------------------------------ rooms */

    protected function room(HTTPRequest $request, ?int $id): DBHTMLText
    {
        $room = $id ? $this->findOr404(FacilityRoom::class, $id) : FacilityRoom::create();
        $values = $room->isInDB()
            ? ['RoomNumber' => $room->RoomNumber, 'FloorInfo' => $room->FloorInfo, 'ZoneID' => $room->ZoneID]
            : ['ZoneID' => (int) $request->getVar('zone') ?: null];

        return $this->renderRoom($room, $this->roomForm($room)->fill($values));
    }

    protected function roomsave(HTTPRequest $request, ?int $id): HTTPResponse|DBHTMLText
    {
        /** @var FacilityRoom $room */
        $room = $id ? $this->findOr404(FacilityRoom::class, $id) : FacilityRoom::create();
        $this->requirePost($request, $this->link('room', $id ?? 'new'));
        $form = $this->roomForm($room);
        $data = $form->read($request);
        $room->RoomNumber = $data['RoomNumber'];
        $room->FloorInfo = $data['FloorInfo'] ?: null;
        $room->ZoneID = (int) ($data['ZoneID'] ?? 0);

        if (!$this->tryWrite($room, $form)) {
            return $this->renderRoom($room, $form);
        }

        return $this->redirect($this->link(), _t(__CLASS__ . '.ROOM_SAVED', '{room} je sačuvana.', ['room' => $room->getTitle()]));
    }

    protected function roomdelete(HTTPRequest $request, ?int $id): HTTPResponse
    {
        /** @var FacilityRoom $room */
        $room = $this->findOr404(FacilityRoom::class, $id);
        $this->requirePost($request, $this->link('room', $id));
        if ($room->Beds()->exists()) {
            return $this->redirect($this->link('room', $id), _t(__CLASS__ . '.ROOM_NOT_EMPTY', 'Soba ima krevete i ne može se obrisati.'), 'error');
        }
        $title = $room->getTitle();
        $room->delete();

        return $this->redirect($this->link(), _t(__CLASS__ . '.ROOM_DELETED', '{room} je obrisana.', ['room' => $title]));
    }

    private function roomForm(FacilityRoom $room): FormSpec
    {
        $zones = [];
        foreach (FacilityZone::get() as $zone) {
            $zones[(int) $zone->ID] = $zone->getBreadcrumb();
        }
        asort($zones, SORT_NATURAL | SORT_FLAG_CASE);
        $labels = $room->fieldLabels(false);

        return (new FormSpec(
            $this->link('roomsave', $room->isInDB() ? (int) $room->ID : null),
            _t(__CLASS__ . '.SAVE', 'Sačuvaj'),
            $this->link()
        ))
            ->add('ZoneID', $labels['Zone'], 'select', ['options' => $zones, 'required' => true, 'empty' => '—'])
            ->add('RoomNumber', $labels['RoomNumber'], 'text', ['required' => true])
            ->add('FloorInfo', $labels['FloorInfo']);
    }

    private function renderRoom(FacilityRoom $room, FormSpec $form): DBHTMLText
    {
        $title = $room->isInDB() ? $room->getFullTitle() : _t(__CLASS__ . '.NEW_ROOM', 'Nova soba');

        return $this->render('Form', [
            'Heading' => $title,
            'Form' => $form->toTemplate(),
            'DeleteAction' => $room->isInDB() ? $this->link('roomdelete', (int) $room->ID) : null,
            'DeleteAllowed' => $room->isInDB() && !$room->Beds()->exists(),
            'BackLink' => $this->link(),
        ], $title);
    }

    /* ------------------------------------------------------------ beds */

    protected function bed(HTTPRequest $request, ?int $id): DBHTMLText
    {
        $bed = $id ? $this->findOr404(FacilityBed::class, $id) : FacilityBed::create();
        $values = $bed->isInDB()
            ? ['BedLabel' => $bed->BedLabel, 'RoomID' => $bed->RoomID]
            : ['RoomID' => (int) $request->getVar('room') ?: null];

        return $this->renderBed($bed, $this->bedForm($bed)->fill($values));
    }

    protected function bedsave(HTTPRequest $request, ?int $id): HTTPResponse|DBHTMLText
    {
        /** @var FacilityBed $bed */
        $bed = $id ? $this->findOr404(FacilityBed::class, $id) : FacilityBed::create();
        $this->requirePost($request, $this->link('bed', $id ?? 'new'));
        $form = $this->bedForm($bed);
        $data = $form->read($request);
        $bed->BedLabel = $data['BedLabel'];
        $bed->RoomID = (int) ($data['RoomID'] ?? 0);
        if (!$bed->RoomID) {
            $form->addError('RoomID', _t(__CLASS__ . '.ROOM_REQUIRED', 'Odaberite sobu.'));
        }

        if (!$this->tryWrite($bed, $form)) {
            return $this->renderBed($bed, $form);
        }

        return $this->redirect($this->link(), _t(__CLASS__ . '.BED_SAVED', 'Krevet „{bed}" je sačuvan.', ['bed' => $bed->BedLabel]));
    }

    protected function beddelete(HTTPRequest $request, ?int $id): HTTPResponse
    {
        /** @var FacilityBed $bed */
        $bed = $this->findOr404(FacilityBed::class, $id);
        $this->requirePost($request, $this->link('bed', $id));
        if ($bed->getIsOccupied() || $bed->Assignments()->exists()) {
            return $this->redirect($this->link('bed', $id), _t(
                __CLASS__ . '.BED_IN_USE',
                'Krevet je zauzet ili ima historiju smještaja i ne može se obrisati.'
            ), 'error');
        }
        $label = (string) $bed->BedLabel;
        $bed->delete();

        return $this->redirect($this->link(), _t(__CLASS__ . '.BED_DELETED', 'Krevet „{bed}" je obrisan.', ['bed' => $label]));
    }

    private function bedForm(FacilityBed $bed): FormSpec
    {
        $rooms = [];
        foreach (FacilityRoom::get() as $room) {
            $rooms[(int) $room->ID] = $room->getFullTitle();
        }
        asort($rooms, SORT_NATURAL | SORT_FLAG_CASE);
        $labels = $bed->fieldLabels(false);

        return (new FormSpec(
            $this->link('bedsave', $bed->isInDB() ? (int) $bed->ID : null),
            _t(__CLASS__ . '.SAVE', 'Sačuvaj'),
            $this->link()
        ))
            ->add('RoomID', $labels['Room'], 'select', ['options' => $rooms, 'required' => true, 'empty' => '—'])
            ->add('BedLabel', $labels['BedLabel'], 'text', ['required' => true, 'placeholder' => _t(__CLASS__ . '.BED_PH', 'npr. Krevet 1 – do prozora')]);
    }

    private function renderBed(FacilityBed $bed, FormSpec $form): DBHTMLText
    {
        $title = $bed->isInDB() ? $bed->getFullTitle() : _t(__CLASS__ . '.NEW_BED', 'Novi krevet');

        return $this->render('Form', [
            'Heading' => $title,
            'Subheading' => $bed->isInDB() ? $bed->getOccupancyLabel() : null,
            'Form' => $form->toTemplate(),
            'ExtraLink' => $bed->isInDB() ? QrPrintController::linkFor('bed', (int) $bed->ID) : null,
            'ExtraLabel' => _t(__CLASS__ . '.PRINT_QR', 'Štampaj QR oznaku'),
            'DeleteAction' => $bed->isInDB() ? $this->link('beddelete', (int) $bed->ID) : null,
            'DeleteAllowed' => $bed->isInDB() && !$bed->getIsOccupied() && !$bed->Assignments()->exists(),
            'BackLink' => $this->link(),
        ], $title);
    }
}
