<?php

use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;

/**
 * The references of a record: added, corrected and removed, for whoever offers it (a page, a tool). Whoever may edit the record
 * may change its references: the current member is asked. Each change is saved whole or not at all, and what is refused throws ValidationException.
 */
class ReferenceActions {

    const FIELDS = ['Name', 'Author', 'Edition', 'Publisher', 'Description', 'Details', 'Page', 'Link', 'Date'];

    /**
     * Adds a reference, unless the record has one that says the same
     *
     * @return array [the reference, whether it was added]
     */
    public static function add(string $class, int $id, array $values): array {
        $new = Reference::create(self::fields($values));
        if (!$new->validate()->isValid()) {
            throw new ValidationException($new->validate());
        }

        return self::change($class, $id, function ($record) use ($new) {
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
    public static function update(string $class, int $id, int $referenceID, array $values): array {
        $values = self::fields($values);
        if (!$values) {
            throw new ValidationException('Nothing to change: give a field of the reference.');
        }

        return self::change($class, $id, function ($record) use ($referenceID, $values) {
            $reference = self::one($record, $referenceID);
            $was = $reference->duplicate(false);
            $reference->update($values)->write();

            return [$was, $reference];
        });
    }

    /** Deletes a reference: what it was, no longer saved */
    public static function remove(string $class, int $id, int $referenceID): Reference {
        return self::change($class, $id, function ($record) use ($referenceID) {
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

    /** The fields of a reference among the values: text trimmed, and null where empty */
    private static function fields(array $values): array {
        return array_map(fn($value) => match (true) {
            is_array($value) => throw new ValidationException('Each field must be one value, not a list.'),
            is_string($value) => trim($value) === '' ? null : trim($value),
            default => $value,
        }, array_intersect_key($values, array_flip(self::FIELDS)));
    }

    /** Runs a change on a record that the current member may edit */
    private static function change(string $class, int $id, callable $change) {
        if (!is_subclass_of($class, DataObject::class) || !$class::has_extension(ReferenceExtension_Many::class)) {
            throw new ValidationException('No such record.');
        }
        $result = null;
        DB::get_conn()->withTransaction(function () use ($class, $id, $change, &$result) {
            // Two calls at once go one after the other: a write that changes nothing holds the record's row, or the whole
            // database where it has no row locks, on every engine. It comes first, so that the record, who may edit it and
            // its references are read as they are now, and stay so
            $table = DataObject::getSchema()->baseDataTable($class);
            DB::prepared_query("UPDATE \"{$table}\" SET \"ClassName\" = \"ClassName\" WHERE \"ID\" = ?", [$id]);
            $record = DataObject::get($class)->byID($id);
            if (!$record || !$record->canView()) {
                throw new ValidationException('No such record.');
            }
            if (!$record->canEdit()) {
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
