<?php

use SilverStripe\Core\Validation\FieldValidation\DateFieldValidator;
use SilverStripe\Core\Validation\FieldValidation\IntFieldValidator;
use SilverStripe\Core\Validation\FieldValidation\UrlFieldValidator;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;

/**
 *
 * @author Hudhaifa Shatnawi <hudhaifa.shatnawi@gmail.com>
 * @version 1.0, Apr 27, 2018 - 12:13:54 AM
 */
class Reference
        extends DataObject {

    private static $table_name = 'Reference';

    private static $db = [
        'Name' => 'Varchar(255)',
        'Author' => 'Varchar(255)',
        'Edition' => 'Varchar(255)',
        'Publisher' => 'Varchar(255)',
        'Description' => 'Varchar(255)',
        'Details' => 'Varchar(255)',
        'Page' => 'Int',
        'Link' => 'Varchar(255)',
        'Date' => 'Date',
    ];
    private static $has_one = [
        'Objects' => DataObject::class,
    ];
    private static $translate = [
        'Name',
        'Author',
        'Edition',
        'Publisher',
        'Description',
        'Details',
        'Date',
    ];
    private static $searchable_fields = [
        'Name' => [
            'field' => TextField::class,
            'filter' => 'PartialMatchFilter'
        ],
        'Author' => [
            'field' => TextField::class,
            'filter' => 'PartialMatchFilter'
        ]
    ];

    public function fieldLabels($includerelations = true) {
        $labels = parent::fieldLabels($includerelations);

        $labels['Name'] = _t('Reference.NAME', 'Name');
        $labels['Author'] = _t('Reference.AUTHOR', 'Author');
        $labels['Edition'] = _t('Reference.EDITION', 'Edition');
        $labels['Publisher'] = _t('Reference.PUBLISHER', 'Publisher');
        $labels['Description'] = _t('Reference.DESCRIPTION', 'Description');
        $labels['Page'] = _t('Reference.PAGE', 'Page');
        $labels['Link'] = _t('Reference.LINK', 'Link');
        $labels['Date'] = _t('Reference.DATE', 'Date');

        return $labels;
    }

    public function getTitle() {
        return $this->Name;
    }

    /** Text is kept trimmed, and null where empty, whoever sets it */
    public function setField(string $fieldName, mixed $value): static {
        if (array_key_exists($fieldName, self::$db)) {
            if (is_array($value)) {
                throw new ValidationException("$fieldName must be text.");
            }
            $value = is_string($value) ? trim($value) : $value;
            $value = $value === '' ? null : $value;
        }

        return parent::setField($fieldName, $value);
    }

    /**
     * What a reference may say, whoever saves it. Only the values that are new are checked, so that an old reference
     * can be corrected one field at a time
     */
    public function validate(): ValidationResult {
        $result = ValidationResult::create();
        $isNew = fn($name) => !$this->isInDB() || $this->isChanged($name, self::CHANGE_VALUE);

        if ($isNew('Name') && $this->getField('Name') === null) {
            $result->addFieldError('Name', 'Name must not be empty.');
        }
        foreach ([
            'Page must be a whole number, 1 or more.' => new IntFieldValidator('Page', $this->dbObject('Page')->getValue(), 1),
            'Link must be a web address that starts with http:// or https://, without spaces.' => new UrlFieldValidator('Link', $this->getField('Link')),
            'Date must be a real day written as YYYY-MM-DD.' => new DateFieldValidator('Date', $this->getField('Date')),
        ] as $message => $validator) {
            $name = strtok($message, ' ');
            if ($isNew($name) && !$validator->validate()->isValid()) {
                $result->addFieldError($name, $message);
            }
        }

        // The framework's own check stops with an error on a date that does not exist
        return $result->isValid() ? parent::validate() : $result;
    }

    /** Whoever may edit the record may add, correct and remove its references */
    public function canCreate($member = null, $context = []) {
        $record = $context['Parent'] ?? null;

        return $record instanceof DataObject && $record->isInDB() ? $record->canEdit($member) : parent::canCreate($member, $context);
    }

    public function canEdit($member = null) {
        $record = $this->referencedRecord();

        return $record ? $record->canEdit($member) : parent::canEdit($member);
    }

    public function canDelete($member = null) {
        $record = $this->referencedRecord();

        return $record ? $record->canEdit($member) : parent::canDelete($member);
    }

    /** The record this is a reference of, where there is one */
    private function referencedRecord(): ?DataObject {
        $record = class_exists((string) $this->ObjectsClass) ? $this->Objects() : null;

        return $record?->isInDB() ? $record : null;
    }

}
