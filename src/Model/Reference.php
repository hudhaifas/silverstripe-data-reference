<?php

use SilverStripe\Core\Validation\FieldValidation\DateFieldValidator;
use SilverStripe\Core\Validation\FieldValidation\IntFieldValidator;
use SilverStripe\Core\Validation\FieldValidation\UrlFieldValidator;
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
    /** What whoever may edit the record may write: a new field stays out until it is named here */
    private static $editable_fields = ['Name', 'Author', 'Edition', 'Publisher', 'Description', 'Details', 'Page', 'Link', 'Date'];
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

        foreach (array_keys(self::$db) as $name) {
            $labels[$name] = _t('Reference.' . strtoupper($name), $name);
        }

        return $labels;
    }

    public function getTitle() {
        return $this->Name;
    }

    /** What a reference may say, whoever saves it. These rules are not asked of an old value that is not changed */
    public function validate(): ValidationResult {
        $result = ValidationResult::create();
        $page = $this->dbObject('Page')->getValue();
        foreach ([
            'Name must not be empty.' => trim((string) $this->Name) !== '',
            'Page must be a whole number, 1 or more.' => (new IntFieldValidator('Page', $page, 1))->validate()->isValid(),
            'Link must be a web address that starts with http:// or https://, without spaces.' => (new UrlFieldValidator('Link', $this->Link))->validate()->isValid(),
            'Date must be a real day written as YYYY-MM-DD.' => (new DateFieldValidator('Date', $this->Date))->validate()->isValid(),
        ] as $message => $valid) {
            $name = strtok($message, ' ');
            if (!$valid && (!$this->isInDB() || $this->isChanged($name, self::CHANGE_VALUE))) {
                $result->addFieldError($name, $message);
            }
        }

        // The framework's own check stops with an error on a date that does not exist
        return $result->isValid() ? parent::validate() : $result;
    }

}
