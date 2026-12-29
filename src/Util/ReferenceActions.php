<?php

use SilverStripe\Core\Validation\FieldValidation\DateFieldValidator;
use SilverStripe\Core\Validation\FieldValidation\IntFieldValidator;
use SilverStripe\Core\Validation\FieldValidation\UrlFieldValidator;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBInt;
use SilverStripe\Security\Member;

/**
 * The references of a record: added, corrected and removed, for whoever offers it (a page, a tool). Who may edit the record
 * may change its references. Each change is saved whole or not at all, and what is refused throws ValidationException.
 */
class ReferenceActions {

    const FIELDS = ['Name', 'Author', 'Edition', 'Publisher', 'Description', 'Details', 'Page', 'Link', 'Date'];

    /**
     * Adds a reference, unless the record has one that says the same
     *
     * @return array [the reference, whether it was added]
     */
    public static function add(string $class, int $id, ?Member $member, array $values): array {
        $values = self::normalise($values + ['Name' => null]);

        return self::change($class, $id, $member, function ($record) use ($values) {
            $new = $record->References()->dataClass()::create($values);
            foreach ($record->References()->sort('ID') as $one) {
                if (self::values($one) === self::values($new)) {
                    return [$one, false];
                }
            }
            $record->References()->add($new);

            return [$new, true];
        });
    }

    /**
     * Changes the values given, and no other; an empty one clears its field
     *
     * @return Reference[] [as it was, as it is now]
     */
    public static function update(string $class, int $id, ?Member $member, int $referenceID, array $values): array {
        $values = self::normalise($values);
        if (!$values) {
            throw new ValidationException('Nothing to change: give a field of the reference.');
        }

        return self::change($class, $id, $member, function ($record) use ($referenceID, $values) {
            $reference = self::one($record, $referenceID);
            $was = $reference->duplicate(false);
            foreach ($values as $name => $value) {
                $reference->$name = $value;
            }
            $reference->write();

            return [$was, $reference];
        });
    }

    /** Deletes a reference: what it was, no longer saved */
    public static function remove(string $class, int $id, ?Member $member, int $referenceID): Reference {
        return self::change($class, $id, $member, function ($record) use ($referenceID) {
            $reference = self::one($record, $referenceID);
            $was = $reference->duplicate(false);
            $reference->delete();

            return $was;
        });
    }

    /** What a reference says, for one that says the same: no page is kept as 0 */
    private static function values(Reference $reference): array {
        return array_map(fn($name) => $name === 'Page' ? (int) $reference->Page : (string) $reference->$name, self::FIELDS);
    }

    /**
     * The fields of a reference among the values, as they are saved: trimmed, and null where empty. Refuses what the model
     * would take: a blank name, a page under 1, and a link that is not a web address, as the page shows it as a link. The
     * sizes are the model's own check
     */
    public static function normalise(array $values): array {
        $values = array_map(function ($value) {
            $value = is_string($value) ? trim($value) : $value;

            return $value === '' ? null : $value;
        }, array_intersect_key($values, array_flip(self::FIELDS)));

        // The model refuses these with an error that is not a ValidationException
        foreach (array_diff_key($values, ['Page' => 1]) as $name => $value) {
            if ($value !== null && !is_string($value)) {
                throw new ValidationException("$name must be text.");
            }
        }
        if (array_key_exists('Name', $values) && $values['Name'] === null) {
            throw new ValidationException('Name must not be empty.');
        }
        if (isset($values['Page'])) {
            $values['Page'] = DBInt::create('Page')->setValue($values['Page'])->getValue();
        }
        foreach ([
            'Page must be a whole number, 1 or more.' => new IntFieldValidator('Page', $values['Page'] ?? null, 1),
            'Link must be a web address that starts with http:// or https://, without spaces.' => new UrlFieldValidator('Link', $values['Link'] ?? null),
            'Date must be a real day written as YYYY-MM-DD.' => new DateFieldValidator('Date', $values['Date'] ?? null),
        ] as $message => $validator) {
            if (!$validator->validate()->isValid()) {
                throw new ValidationException($message);
            }
        }

        return $values;
    }

    /** Runs a change on a record the member may edit */
    private static function change(string $class, int $id, ?Member $member, callable $change) {
        $related = is_subclass_of($class, DataObject::class) ? DataObject::getSchema()->hasManyComponent($class, 'References') : null;
        if (!$related || !is_a($related, Reference::class, true)) {
            throw new ValidationException('No such record.');
        }
        $result = null;
        DB::get_conn()->withTransaction(function () use ($class, $id, $member, $change, &$result) {
            // Two calls at once go one after the other: a write that changes nothing holds the record's row, or the whole
            // database where it has no row locks, on every engine
            $table = DataObject::getSchema()->baseDataTable($class);
            DB::prepared_query("UPDATE \"{$table}\" SET \"ClassName\" = \"ClassName\" WHERE \"ID\" = ?", [$id]);
            $record = DataObject::get($class)->byID($id);
            if (!$record || !$record->canView($member)) {
                throw new ValidationException('No such record.');
            }
            if (!$record->canEdit($member)) {
                throw new ValidationException('The member may not edit this record.');
            }
            $result = $change($record);
        });

        return $result;
    }

    /** The record's reference of this ID */
    private static function one(DataObject $record, int $id): Reference {
        $reference = $record->References()->byID($id);
        if (!$reference) {
            throw new ValidationException('This record has no reference with this ReferenceID. Read the record again.');
        }

        return $reference;
    }
}
