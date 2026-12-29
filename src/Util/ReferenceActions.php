<?php

use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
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
        $new = Reference::create(array_filter(self::checked(['Name' => $values['Name'] ?? ''] + $values)));

        return self::change($class, $id, $member, function ($record) use ($new) {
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
        $values = self::checked($values);
        if (!$values) {
            throw new ValidationException('Nothing to change: give a field of the reference.');
        }

        return self::change($class, $id, $member, function ($record) use ($referenceID, $values) {
            $reference = self::one($record, $referenceID);
            $was = $reference->duplicate(false);
            foreach ($values as $name => $value) {
                $reference->$name = $value === '' ? null : $value;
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

    /** What a reference says */
    private static function values(Reference $reference): array {
        return array_map(fn($name) => (string) ($reference->$name ?: ''), self::FIELDS);
    }

    /** The fields of a reference among the values, trimmed */
    private static function checked(array $values): array {
        $values = array_map(fn($value) => is_string($value) ? trim($value) : $value, array_intersect_key($values, array_flip(self::FIELDS)));
        if (array_key_exists('Name', $values) && (string) $values['Name'] === '') {
            throw new ValidationException('Name must not be empty.');
        }
        // The page shows it as a link, so nothing but a web address
        $link = (string) ($values['Link'] ?? '');
        if ($link !== '' && (!preg_match('~^https?://[^\s\p{Cc}]+$~iuD', $link) || !parse_url($link, PHP_URL_HOST))) {
            throw new ValidationException('Link must be a web address that starts with http:// or https://, without spaces.');
        }
        $date = (string) ($values['Date'] ?? '');
        if ($date !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $part) || !checkdate((int) $part[2], (int) $part[3], (int) $part[1]))) {
            throw new ValidationException('Date must be a real day written as YYYY-MM-DD.');
        }

        return $values;
    }

    /** Runs a change on a record the member may edit */
    private static function change(string $class, int $id, ?Member $member, callable $change) {
        if (!is_subclass_of($class, DataObject::class) || !DataObject::getSchema()->hasManyComponent($class, 'References')) {
            throw new ValidationException('No such record.');
        }
        $result = null;
        DB::get_conn()->withTransaction(function () use ($class, $id, $member, $change, &$result) {
            // The record's row is held, so two calls at once are one after the other
            $table = DataObject::getSchema()->baseDataTable($class);
            DB::prepared_query("SELECT \"ID\" FROM \"{$table}\" WHERE \"ID\" = ? FOR UPDATE", [$id]);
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
