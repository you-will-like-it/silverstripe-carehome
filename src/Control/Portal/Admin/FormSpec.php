<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal\Admin;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;

/**
 * Small form model for the frontend administration: field definitions, typed reading of
 * POST data, field errors (incl. those of DataObject::validate()) and rendering data for
 * templates/YouWillLikeIT/CareHome/Portal/Admin/Includes/Form.ss.
 *
 * Field types: text, email, tel, password, textarea, number, date, time, select,
 * checkbox, checkboxes, file, heading.
 */
final class FormSpec
{
    /** @var array<string,array<string,mixed>> */
    private array $fields = [];

    /** @var array<string,mixed> */
    private array $values = [];

    /** @var array<string,string> */
    private array $errors = [];

    private ?string $formError = null;

    public function __construct(
        private readonly string $action,
        private readonly string $submitLabel,
        private readonly ?string $cancelLink = null,
    ) {
    }

    /**
     * @param array<string,mixed> $options extra keys: options (value=>label), required, description,
     *                                     placeholder, rows, attrs (array), accept
     */
    public function add(string $name, string $label, string $type = 'text', array $options = []): self
    {
        $this->fields[$name] = ['name' => $name, 'label' => $label, 'type' => $type] + $options;

        return $this;
    }

    public function heading(string $label, ?string $description = null): self
    {
        return $this->add('__h' . count($this->fields), $label, 'heading', ['description' => $description]);
    }

    /**
     * @param array<string,mixed> $values
     */
    public function fill(array $values): self
    {
        foreach ($values as $name => $value) {
            if (isset($this->fields[$name])) {
                $this->values[$name] = $value;
            }
        }

        return $this;
    }

    /**
     * Reads and type-converts the posted values of all fields. Conversion problems become field errors.
     *
     * @return array<string,mixed>
     */
    public function read(HTTPRequest $request): array
    {
        $data = [];
        foreach ($this->fields as $name => $field) {
            $raw = $request->postVar($name);
            $label = (string) $field['label'];
            $value = match ($field['type']) {
                'heading' => null,
                'checkbox' => (bool) $raw,
                'checkboxes' => $this->readSet($raw, $field),
                'file' => is_array($raw) && ($raw['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? $raw : null,
                'number' => $this->readNumber($name, $raw, $label),
                'date' => $this->readDate($name, $raw, $label),
                'time' => $this->readTime($name, $raw, $label),
                'select' => $this->readSelect($name, $raw, $field),
                default => is_string($raw) ? trim($raw) : '',
            };
            if ($field['type'] === 'heading') {
                continue;
            }
            if (!empty($field['required']) && ($value === '' || $value === null || $value === [])) {
                $this->errors[$name] ??= _t(__CLASS__ . '.REQUIRED', 'Obavezno polje.');
            }
            $data[$name] = $value;
            // password and file inputs are never echoed back into the form
            if (!in_array($field['type'], ['password', 'file'], true)) {
                $this->values[$name] = $value;
            }
        }

        return $data;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [] || $this->formError !== null;
    }

    public function addError(string $field, string $message): self
    {
        if (isset($this->fields[$field])) {
            $this->errors[$field] = $message;
        } else {
            $this->formError = trim(($this->formError ?? '') . ' ' . $message);
        }

        return $this;
    }

    /**
     * Maps a model ValidationException to field errors (fields of this form) or a form error.
     */
    public function absorb(ValidationException $e): self
    {
        foreach ($e->getResult()->getMessages() as $message) {
            $this->addError((string) ($message['fieldName'] ?? ''), (string) $message['message']);
        }
        if (!$this->hasErrors()) {
            $this->formError = $e->getMessage();
        }

        return $this;
    }

    public function toTemplate(): ArrayData
    {
        $fields = ArrayList::create();
        foreach ($this->fields as $name => $field) {
            $value = $this->values[$name] ?? null;
            $options = ArrayList::create();
            foreach ((array) ($field['options'] ?? []) as $optionValue => $optionLabel) {
                $selected = is_array($value)
                    ? in_array((string) $optionValue, array_map('strval', $value), true)
                    : ($value !== null && (string) $value === (string) $optionValue);
                $options->push(ArrayData::create([
                    'Value' => (string) $optionValue,
                    'Label' => (string) $optionLabel,
                    'Selected' => $selected,
                ]));
            }
            $type = (string) $field['type'];
            $fields->push(ArrayData::create([
                'Name' => $name,
                'ID' => 'f-' . preg_replace('/[^a-z0-9]+/i', '-', $name),
                'Label' => $field['label'],
                'Type' => $type,
                'InputType' => in_array($type, ['text', 'email', 'tel', 'password', 'number', 'date', 'time'], true) ? $type : 'text',
                'IsInput' => in_array($type, ['text', 'email', 'tel', 'password', 'number', 'date', 'time'], true),
                'IsTextarea' => $type === 'textarea',
                'IsSelect' => $type === 'select',
                'IsCheckbox' => $type === 'checkbox',
                'IsCheckboxes' => $type === 'checkboxes',
                'IsFile' => $type === 'file',
                'IsHeading' => $type === 'heading',
                'Value' => is_scalar($value) ? (string) ($type === 'time' ? substr((string) $value, 0, 5) : $value) : '',
                'Checked' => $type === 'checkbox' && $value,
                'Options' => $options,
                'EmptyOption' => $field['empty'] ?? null,
                'Required' => !empty($field['required']),
                'Description' => $field['description'] ?? null,
                'Placeholder' => $field['placeholder'] ?? null,
                'Rows' => (int) ($field['rows'] ?? 3),
                'Accept' => $field['accept'] ?? null,
                'Step' => $field['step'] ?? null,
                'Error' => $this->errors[$name] ?? null,
                'Wide' => !empty($field['wide']) || in_array($type, ['textarea', 'checkboxes', 'heading'], true),
            ]));
        }

        return ArrayData::create([
            'Action' => $this->action,
            'SubmitLabel' => $this->submitLabel,
            'CancelLink' => $this->cancelLink,
            'Fields' => $fields,
            'FormError' => $this->formError,
            'HasErrors' => $this->hasErrors(),
            'Multipart' => (bool) array_filter($this->fields, static fn (array $f): bool => $f['type'] === 'file'),
        ]);
    }

    /**
     * @return list<string>
     */
    private function readSet(mixed $raw, array $field): array
    {
        $allowed = array_map('strval', array_keys((array) ($field['options'] ?? [])));

        return array_values(array_intersect(array_map('strval', (array) ($raw ?? [])), $allowed));
    }

    private function readNumber(string $name, mixed $raw, string $label): ?string
    {
        $raw = is_string($raw) ? str_replace(',', '.', trim($raw)) : '';
        if ($raw === '') {
            return null;
        }
        if (!is_numeric($raw)) {
            $this->errors[$name] = _t(__CLASS__ . '.NUMBER', '{label}: unesite broj.', ['label' => $label]);

            return null;
        }

        return $raw;
    }

    private function readDate(string $name, mixed $raw, string $label): ?string
    {
        $raw = is_string($raw) ? trim($raw) : '';
        if ($raw === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if (!$date || $date->format('Y-m-d') !== $raw) {
            $this->errors[$name] = _t(__CLASS__ . '.DATE', '{label}: neispravan datum.', ['label' => $label]);

            return null;
        }

        return $raw;
    }

    private function readTime(string $name, mixed $raw, string $label): ?string
    {
        $raw = is_string($raw) ? trim($raw) : '';
        if ($raw === '') {
            return null;
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $raw)) {
            $this->errors[$name] = _t(__CLASS__ . '.TIME', '{label}: neispravno vrijeme.', ['label' => $label]);

            return null;
        }

        return strlen($raw) === 5 ? $raw . ':00' : $raw;
    }

    private function readSelect(string $name, mixed $raw, array $field): ?string
    {
        $raw = is_scalar($raw) ? (string) $raw : '';
        if ($raw === '') {
            return null;
        }
        if (!array_key_exists($raw, (array) ($field['options'] ?? []))) {
            $this->errors[$name] = _t(__CLASS__ . '.OPTION', 'Neispravan izbor.');

            return null;
        }

        return $raw;
    }
}
